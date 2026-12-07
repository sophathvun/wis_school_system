<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        \App\Support\WmiPermissions::registerMissing();
    }

    public function down(): void
    {
        // Preserve permissions that may already have been granted to users and roles.
    }
};
