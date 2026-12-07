<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jobs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('company_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('title');
            $table->string('slug');
            $table->longText('description');
            $table->text('requirements')->nullable();
            $table->string('location')->nullable();

            $table->enum('employment_type', [
                'full_time',
                'part_time',
                'contract',
                'internship',
            ]);

            $table->enum('workplace_type', [
                'onsite',
                'hybrid',
                'remote',
            ])->default('onsite');

            $table->decimal('salary_min', 12, 2)->nullable();
            $table->decimal('salary_max', 12, 2)->nullable();
            $table->string('salary_currency', 3)->nullable();

            $table->enum('status', [
                'draft',
                'published',
                'closed',
                'expired',
            ])->default('draft');

            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();

            $table->timestamps();

            $table->unique(['company_id', 'slug']);
            $table->index(['status', 'published_at']);
            $table->index(['location', 'workplace_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jobs');
    }
};