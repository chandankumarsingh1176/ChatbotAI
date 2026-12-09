<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('knowledge_documents')) {
            Schema::create('knowledge_documents', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('tenant_id')->index();
                $table->string('title', 200);
                $table->string('category', 100)->nullable();
                $table->string('source_type', 30)->default('text');
                $table->longText('raw_content');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('knowledge_chunks')) {
            Schema::create('knowledge_chunks', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('tenant_id')->index();
                $table->unsignedBigInteger('document_id')->index();
                $table->text('content');
                $table->text('keywords')->nullable();
                $table->integer('chunk_index')->default(0);
                $table->timestamps();

                $table->foreign('document_id')->references('id')->on('knowledge_documents')->onDelete('cascade');
            });
        }

        if (Schema::hasTable('tenants')) {
            Schema::table('tenants', function (Blueprint $table) {
                if (!Schema::hasColumn('tenants', 'whatsapp_phone_id')) {
                    $table->string('whatsapp_phone_id', 100)->nullable()->index();
                }
                if (!Schema::hasColumn('tenants', 'whatsapp_token_enc')) {
                    $table->text('whatsapp_token_enc')->nullable();
                }
                if (!Schema::hasColumn('tenants', 'whatsapp_verify_token')) {
                    $table->string('whatsapp_verify_token', 100)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('knowledge_chunks');
        Schema::dropIfExists('knowledge_documents');
    }
};
