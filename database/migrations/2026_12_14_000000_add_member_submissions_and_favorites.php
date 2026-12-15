<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive changes for member book submissions, moderation and private
     * favorites. `books.status` keeps its existing draft/published values;
     * moderation is tracked separately so no table rebuild is required.
     */
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table): void {
            $table->boolean('is_member_submission')->default(false);
            $table->string('review_status')->default('none');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedBigInteger('reviewed_by_user_id')->nullable();
            $table->text('moderation_note')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->unsignedInteger('revision')->default(0);

            $table->index(['is_member_submission', 'review_status']);
            $table->index(['created_by_user_id', 'is_member_submission']);
        });

        Schema::create('book_favorites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('book_id')->constrained('books')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['user_id', 'book_id']);
            $table->index('book_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_favorites');

        Schema::table('books', function (Blueprint $table): void {
            $table->dropIndex(['created_by_user_id', 'is_member_submission']);
            $table->dropIndex(['is_member_submission', 'review_status']);
            $table->dropColumn([
                'is_member_submission',
                'review_status',
                'submitted_at',
                'reviewed_at',
                'reviewed_by_user_id',
                'moderation_note',
                'removed_at',
                'revision',
            ]);
        });
    }
};
