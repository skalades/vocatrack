<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambah indeks performa hasil audit skalabilitas database.
     */
    public function up(): void
    {
        if (Schema::hasTable('attendance_requests')) {
            Schema::table('attendance_requests', function (Blueprint $table) {
                if (! Schema::hasIndex('attendance_requests', 'idx_att_req_spkl_status_dates')) {
                    $table->index(['student_pkl_id', 'status', 'start_date', 'end_date'], 'idx_att_req_spkl_status_dates');
                }
                if (! Schema::hasIndex('attendance_requests', 'idx_att_req_school_status_created')) {
                    $table->index(['school_id', 'status', 'created_at'], 'idx_att_req_school_status_created');
                }
            });
        }

        if (Schema::hasTable('students')) {
            Schema::table('students', function (Blueprint $table) {
                if (Schema::hasColumn('students', 'academic_status')) {
                    if (! Schema::hasIndex('students', 'idx_students_class_status')) {
                        $table->index(['class_id', 'academic_status'], 'idx_students_class_status');
                    }
                } elseif (! Schema::hasIndex('students', 'idx_students_class_id')) {
                    $table->index('class_id', 'idx_students_class_id');
                }
            });
        }

        if (Schema::hasTable('student_pkl')) {
            Schema::table('student_pkl', function (Blueprint $table) {
                if (! Schema::hasIndex('student_pkl', 'idx_student_pkl_school_status')) {
                    $table->index(['school_id', 'status'], 'idx_student_pkl_school_status');
                }
                if (! Schema::hasIndex('student_pkl', 'idx_student_pkl_teacher_status')) {
                    $table->index(['teacher_id', 'status'], 'idx_student_pkl_teacher_status');
                }
                if (! Schema::hasIndex('student_pkl', 'idx_student_pkl_student_status')) {
                    $table->index(['student_id', 'status'], 'idx_student_pkl_student_status');
                }
            });
        }

        if (Schema::hasTable('school_subscriptions')) {
            Schema::table('school_subscriptions', function (Blueprint $table) {
                if (! Schema::hasIndex('school_subscriptions', 'idx_school_subs_school_end')) {
                    $table->index(['school_id', 'end_date'], 'idx_school_subs_school_end');
                }
            });
        }

        if (Schema::hasTable('journal_photos')) {
            Schema::table('journal_photos', function (Blueprint $table) {
                if (! Schema::hasIndex('journal_photos', 'idx_journal_photos_journal')) {
                    $table->index('journal_id', 'idx_journal_photos_journal');
                }
            });
        }

        if (Schema::hasTable('journal_approvals')) {
            Schema::table('journal_approvals', function (Blueprint $table) {
                if (! Schema::hasIndex('journal_approvals', 'idx_journal_approvals_lookup')) {
                    $table->index(['journal_id', 'role_level', 'status'], 'idx_journal_approvals_lookup');
                }
            });
        }

        if (Schema::hasTable('incident_followups')) {
            Schema::table('incident_followups', function (Blueprint $table) {
                if (! Schema::hasIndex('incident_followups', 'idx_incident_followups_report_created')) {
                    $table->index(['incident_report_id', 'created_at'], 'idx_incident_followups_report_created');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('incident_followups')) {
            Schema::table('incident_followups', function (Blueprint $table) {
                if (Schema::hasIndex('incident_followups', 'idx_incident_followups_report_created')) {
                    $table->dropIndex('idx_incident_followups_report_created');
                }
            });
        }

        if (Schema::hasTable('journal_approvals')) {
            Schema::table('journal_approvals', function (Blueprint $table) {
                if (Schema::hasIndex('journal_approvals', 'idx_journal_approvals_lookup')) {
                    $table->dropIndex('idx_journal_approvals_lookup');
                }
            });
        }

        if (Schema::hasTable('journal_photos')) {
            Schema::table('journal_photos', function (Blueprint $table) {
                if (Schema::hasIndex('journal_photos', 'idx_journal_photos_journal')) {
                    $table->dropIndex('idx_journal_photos_journal');
                }
            });
        }

        if (Schema::hasTable('school_subscriptions')) {
            Schema::table('school_subscriptions', function (Blueprint $table) {
                if (Schema::hasIndex('school_subscriptions', 'idx_school_subs_school_end')) {
                    $table->dropIndex('idx_school_subs_school_end');
                }
            });
        }

        if (Schema::hasTable('student_pkl')) {
            Schema::table('student_pkl', function (Blueprint $table) {
                if (Schema::hasIndex('student_pkl', 'idx_student_pkl_school_status')) {
                    $table->dropIndex('idx_student_pkl_school_status');
                }
                if (Schema::hasIndex('student_pkl', 'idx_student_pkl_teacher_status')) {
                    $table->dropIndex('idx_student_pkl_teacher_status');
                }
                if (Schema::hasIndex('student_pkl', 'idx_student_pkl_student_status')) {
                    $table->dropIndex('idx_student_pkl_student_status');
                }
            });
        }

        if (Schema::hasTable('students')) {
            Schema::table('students', function (Blueprint $table) {
                if (Schema::hasIndex('students', 'idx_students_class_status')) {
                    $table->dropIndex('idx_students_class_status');
                }
                if (Schema::hasIndex('students', 'idx_students_class_id')) {
                    $table->dropIndex('idx_students_class_id');
                }
            });
        }

        if (Schema::hasTable('attendance_requests')) {
            Schema::table('attendance_requests', function (Blueprint $table) {
                if (Schema::hasIndex('attendance_requests', 'idx_att_req_spkl_status_dates')) {
                    $table->dropIndex('idx_att_req_spkl_status_dates');
                }
                if (Schema::hasIndex('attendance_requests', 'idx_att_req_school_status_created')) {
                    $table->dropIndex('idx_att_req_school_status_created');
                }
            });
        }
    }
};
