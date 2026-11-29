<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function getConnection(): ?string
    {
        return config('feedback-widget.database_connection');
    }

    public function up(): void
    {
        Schema::connection($this->getConnection())->create('feedback_submissions', function (Blueprint $table) {
            $table->string('id', 26)->primary(); // ULID
            $table->string('site');
            $table->string('reporter_id');
            $table->string('reporter_name');
            $table->string('reporter_email')->nullable();
            $table->string('title');
            $table->string('type');
            $table->text('page_url');
            $table->longText('payload_json')->nullable();
            $table->text('image_url')->nullable();
            $table->string('image_backup_path')->nullable();
            $table->string('status', 16)->default('pending')->index(); // pending／created／failed
            $table->unsignedBigInteger('issue_number')->nullable();
            $table->text('issue_url')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('feedback_submissions');
    }
};
