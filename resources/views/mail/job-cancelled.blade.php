@php $isGc = $scope === \App\Mail\JobCancelledMail::SCOPE_GC; @endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: Arial, sans-serif; color: #333; margin: 0; padding: 0; background: #f4f4f4; }
        .wrapper { max-width: 600px; margin: 30px auto; background: #fff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
        .header { background: #dc2626; color: #fff; padding: 28px 32px; }
        .header h1 { margin: 0; font-size: 20px; }
        .header p { margin: 6px 0 0; font-size: 14px; opacity: 0.85; }
        .body { padding: 28px 32px; font-size: 15px; color: #1e293b; line-height: 1.7; }
        .meta { margin-bottom: 20px; }
        .meta p { margin: 4px 0; font-size: 15px; }
        .meta strong { color: #1e293b; }
        .paragraph { margin-bottom: 18px; }
        .closing { margin-top: 24px; font-size: 15px; }
        .footer { padding: 16px 32px; font-size: 12px; color: #94a3b8; border-top: 1px solid #e2e8f0; }
    </style>
</head>
<body>
<div class="wrapper">
    <div class="header">
        @if($isGc)
            <h1>GC Removed</h1>
            <p>You were removed from a GC on one of your jobs.</p>
        @else
            <h1>Job Cancelled</h1>
            <p>A job assigned to you was cancelled.</p>
        @endif
    </div>

    <div class="body">
        <div class="meta">
            <p>Hi {{ $estimatorName }},</p>
            <p><strong>Job:</strong> {{ $title }}</p>
            @if($dueDate)
            <p><strong>Due:</strong> {{ $dueDate }}</p>
            @endif
            @if($reason)
            <p><strong>Reason:</strong> {{ $reason }}</p>
            @endif
        </div>

        <div class="paragraph">
            @if($isGc)
                You were removed from <strong>{{ implode(', ', $gcNames) }}</strong> on this job. You no longer need to work on it for this GC.
                The job continues for its other GCs.
            @else
                This job was cancelled or is no longer being bid. You no longer need to work on it.
            @endif
        </div>

        <div class="paragraph">
            If you believe this was done in error, please contact the estimating coordinator immediately.
        </div>

        <div class="closing">
            Thank you for your teamwork.
        </div>
    </div>

    <div class="footer">
        This is an automated notification from the Bid Project system.
    </div>
</div>
</body>
</html>
