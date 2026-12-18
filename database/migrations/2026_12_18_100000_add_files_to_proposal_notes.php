<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An entry can now be just files (e.g. a revised proposal PDF) with no text.
        Schema::table('proposal_notes', function (Blueprint $table) {
            $table->text('body')->nullable()->change();
        });

        Schema::create('proposal_note_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proposal_note_id')->constrained()->onDelete('cascade');
            $table->string('path');
            $table->string('name');
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proposal_note_files');

        Schema::table('proposal_notes', function (Blueprint $table) {
            $table->text('body')->nullable(false)->change();
        });
    }
};
