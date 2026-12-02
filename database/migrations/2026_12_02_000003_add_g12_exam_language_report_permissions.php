<?php
use Illuminate\Database\Migrations\Migration;
return new class extends Migration {
    public function up(): void { \App\Support\G12NationalExamPermissions::registerMissing(); }
    public function down(): void { /* Preserve assigned permissions. */ }
};
