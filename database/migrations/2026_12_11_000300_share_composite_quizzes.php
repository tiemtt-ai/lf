<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ADR-0041 Amendment 1.2 (D9.4): a Bài thi tổ hợp takes the three sharing levels like a single quiz. No new column: what
 * teachers reach today stays reachable, so an admin's published composite becomes Cả trung tâm.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A creator is a user of the row's own tenant, so their role alone says whether an admin made it.
        DB::table('core_assessment_quizzes')->where('quiz_kind', 'composite')->where('status', 'published')->where('is_shared', false)
            ->whereIn('created_by', DB::table('users')->select('id')->where('role', 'customer_admin'))
            ->update(['is_shared' => true, 'shared_by' => DB::raw('created_by'), 'shared_at' => now()]);
    }

    /** Back to the old rule: a composite keeps no level of its own. */
    public function down(): void
    {
        $composites = DB::table('core_assessment_quizzes')->select('id')->where('quiz_kind', 'composite');
        DB::table('core_assessment_shares')->whereIn('quiz_id', $composites)->delete();
        DB::table('core_assessment_quizzes')->where('quiz_kind', 'composite')->where('is_shared', true)
            ->update(['is_shared' => false, 'shared_by' => null, 'shared_at' => null]);
    }
};
