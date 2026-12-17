<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        \App\Support\WmiPermissions::registerMissing();
    }

    public function down(): void
    {
        // Keep existing grants for roles, departments and individual users.
    }
};
