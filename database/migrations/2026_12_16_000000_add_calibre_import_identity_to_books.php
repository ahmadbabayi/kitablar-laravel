<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive identity for OPF/Calibre imports. The value is the normalized
     * OPF UUID when the source declares one, otherwise a deterministic
     * source-derived fallback. A unique index lets the database arbitrate
     * concurrent imports of the same identity; SQLite permits many NULLs, so
     * books created by other flows are unaffected.
     *
     * The index also covers soft-deleted rows, so a trashed import keeps
     * blocking its identity until it is restored or hard-deleted. A UUID-less
     * source derives its identity from its path, so moving or renaming the
     * OPF changes that identity.
     */
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table): void {
            $table->string('import_identity')->nullable();
            $table->unique('import_identity');
        });
    }

    public function down(): void
    {
        Schema::table('books', function (Blueprint $table): void {
            $table->dropUnique(['import_identity']);
            $table->dropColumn('import_identity');
        });
    }
};
