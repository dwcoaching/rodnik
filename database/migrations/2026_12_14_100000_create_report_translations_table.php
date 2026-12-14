<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->unique()->constrained()->cascadeOnDelete();
            // sha256 of the comment these texts were made from; a different comment makes them stale.
            $table->char('source_hash', 64);
            $table->string('source_locale', 16)->nullable();
            // Null means "show the original": the comment is already in that language, or has nothing to translate.
            $table->text('comment_ru')->nullable();
            $table->text('comment_en')->nullable();
            $table->string('status', 16);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->string('model')->nullable();
            $table->unsignedSmallInteger('prompt_version');
            $table->timestamps();

            $table->index(['status', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_translations');
    }
};
