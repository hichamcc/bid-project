<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

/**
 * Sent when an estimator's work is deleted: the whole job (Distribution > Delete),
 * one project (Project Management > Delete) or one GC of a job (Distribution > Remove GC).
 * Takes plain values because the records are already deleted when it is sent.
 */
class JobCancelledMail extends Mailable
{
    use Queueable, SerializesModels;

    public const SCOPE_JOB     = 'job';
    public const SCOPE_PROJECT = 'project';
    public const SCOPE_GC      = 'gc';

    /**
     * @param string   $title   Job number + project name, e.g. "26989 — NCSSM ROYALL RESIDENCE HALL"
     * @param string[] $gcNames GCs the estimator had on it (for SCOPE_GC: the removed GC)
     * @param string|null $dueDate The estimator's due date, already formatted
     * @param string|null $reason  Why it was deleted, typed by the admin
     */
    public function __construct(
        public string $estimatorName,
        public string $title,
        public array $gcNames,
        public string $scope = self::SCOPE_JOB,
        public ?string $dueDate = null,
        public ?string $reason = null,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->scope === self::SCOPE_GC
            ? "GC Removed — {$this->title} — " . implode(', ', $this->gcNames)
            : "Job Cancelled — {$this->title}";

        return new Envelope(
            subject: $subject,
            cc: [new Address('commercial.admin@artelye.com')],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.job-cancelled',
        );
    }

    public function attachments(): array
    {
        return [];
    }

    /**
     * Send a batch of [email, JobCancelledMail] pairs. Runs after the delete, so a failed
     * email is reported but never undoes it. 600ms apart: Resend allows max 2 req/sec.
     */
    public static function sendAll(array $messages): void
    {
        foreach (array_values($messages) as $index => [$email, $mail]) {
            if ($index > 0) {
                usleep(600000);
            }
            try {
                Mail::to($email)->send($mail);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
