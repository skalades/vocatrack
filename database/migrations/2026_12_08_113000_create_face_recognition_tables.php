<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_face_samples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('student_pkl_id')->constrained('student_pkl')->cascadeOnDelete();
            $table->foreignId('attendance_id')->nullable()->constrained('attendances')->nullOnDelete();
            $table->string('photo_source', 24)->default('checkin'); // checkin, checkout, manual_enrollment
            $table->string('photo_path', 255);
            $table->date('captured_date')->nullable();
            $table->longText('embedding')->nullable();
            $table->unsignedSmallInteger('face_count')->default(0);
            $table->decimal('quality_score', 5, 2)->default(0);
            $table->decimal('similarity_to_centroid', 5, 2)->nullable();
            $table->boolean('is_included')->default(false);
            $table->boolean('is_anchor')->default(false);
            $table->string('excluded_reason', 48)->nullable();
            $table->string('model_version', 48)->nullable();
            $table->timestamps();

            $table->unique(['student_pkl_id', 'photo_path'], 'uniq_spkl_face_sample_path');
            $table->index(['school_id', 'student_pkl_id', 'is_included'], 'idx_face_samples_spkl_inc');
            $table->index(['attendance_id', 'photo_source'], 'idx_face_samples_att_src');
        });

        Schema::create('student_face_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('student_pkl_id')->unique()->constrained('student_pkl')->cascadeOnDelete();
            $table->string('status', 32)->default('uncalibrated'); // uncalibrated, ready, needs_review, no_valid_sample
            $table->longText('centroid_embedding')->nullable();
            $table->foreignId('anchor_sample_id')->nullable()->constrained('student_face_samples')->nullOnDelete();
            $table->unsignedInteger('samples_count')->default(0);
            $table->unsignedInteger('outliers_count')->default(0);
            $table->decimal('consistency_score', 5, 2)->nullable();
            $table->string('model_version', 48)->nullable();
            $table->timestamp('last_calibrated_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'status'], 'idx_face_profiles_school_status');
        });

        Schema::create('face_calibration_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('run_type', 36)->default('analyze_new_photos'); // analyze_new_photos, recalculate_centroids, full_rescan_raw
            $table->string('status', 24)->default('queued'); // queued, running, completed, failed
            $table->unsignedInteger('total_photos')->default(0);
            $table->unsignedInteger('processed_photos')->default(0);
            $table->unsignedInteger('valid_samples')->default(0);
            $table->unsignedInteger('ready_students')->default(0);
            $table->unsignedInteger('flagged_students')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'status', 'created_at'], 'idx_face_runs_school_status');
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->string('checkin_face_status', 32)->nullable()->after('is_mock_detected');
            $table->decimal('checkin_face_score', 5, 2)->nullable()->after('checkin_face_status');
            $table->unsignedBigInteger('checkin_face_matched_sample_id')->nullable()->after('checkin_face_score');

            $table->string('checkout_face_status', 32)->nullable()->after('is_checkout_mock_detected');
            $table->decimal('checkout_face_score', 5, 2)->nullable()->after('checkout_face_status');
            $table->unsignedBigInteger('checkout_face_matched_sample_id')->nullable()->after('checkout_face_score');

            $table->index(['school_id', 'date', 'checkin_face_status'], 'idx_att_school_date_face_in');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropIndex('idx_att_school_date_face_in');
            $table->dropColumn([
                'checkin_face_status',
                'checkin_face_score',
                'checkin_face_matched_sample_id',
                'checkout_face_status',
                'checkout_face_score',
                'checkout_face_matched_sample_id',
            ]);
        });

        Schema::dropIfExists('face_calibration_runs');
        Schema::dropIfExists('student_face_profiles');
        Schema::dropIfExists('student_face_samples');
    }
};
