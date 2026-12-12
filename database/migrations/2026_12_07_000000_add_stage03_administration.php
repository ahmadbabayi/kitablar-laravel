<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive changes for the Stage 03 application and administration
     * surface. Historical migrations are left untouched.
     */
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table): void {
            $table->boolean('featured')->default(false);
            $table->timestamp('deleted_at')->nullable();
            $table->index(['status', 'featured']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true);
        });

        Schema::table('contact_messages', function (Blueprint $table): void {
            $table->text('internal_note')->nullable();
        });

        Schema::table('book_files', function (Blueprint $table): void {
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->string('auditable_type')->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->text('details')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['auditable_type', 'auditable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');

        Schema::table('book_files', function (Blueprint $table): void {
            $table->dropColumn(['mime_type', 'size', 'updated_at']);
        });

        Schema::table('contact_messages', function (Blueprint $table): void {
            $table->dropColumn('internal_note');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('is_active');
        });

        Schema::table('books', function (Blueprint $table): void {
            $table->dropIndex(['status', 'featured']);
            $table->dropColumn(['featured', 'deleted_at']);
        });
    }
};
