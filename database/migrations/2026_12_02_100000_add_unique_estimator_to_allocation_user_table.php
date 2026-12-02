<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An estimator can only be on a job once. Older Project Management saves could attach
     * the same estimator twice; keep one row per (allocation, estimator) — "submitted" if
     * any of the duplicates was submitted — then enforce it with a unique index.
     */
    public function up(): void
    {
        $duplicates = DB::table('allocation_user')
            ->select('allocation_id', 'user_id')
            ->groupBy('allocation_id', 'user_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $dup) {
            $rows = DB::table('allocation_user')
                ->where('allocation_id', $dup->allocation_id)
                ->where('user_id', $dup->user_id)
                ->orderBy('id')
                ->get();

            $keep = $rows->first();
            $status = $rows->contains('status', 'submitted') ? 'submitted' : $keep->status;

            DB::table('allocation_user')->where('id', $keep->id)->update(['status' => $status]);
            DB::table('allocation_user')
                ->whereIn('id', $rows->pluck('id')->reject(fn($id) => $id === $keep->id))
                ->delete();
        }

        Schema::table('allocation_user', function (Blueprint $table) {
            $table->unique(['allocation_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::table('allocation_user', function (Blueprint $table) {
            $table->dropUnique(['allocation_id', 'user_id']);
        });
    }
};
