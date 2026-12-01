<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// All Giftkoo tables. Run with:  php artisan migrate --seed

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('email', 190);
            $table->string('phone', 30)->default('');
            $table->string('gst', 30)->default('');
            $table->string('logo')->default('');
            $table->decimal('wallet_balance', 12, 2)->default(0);
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamp('created_at')->useCurrent();
        });

        // One login table for all three roles.
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->enum('role', ['super_admin', 'company', 'employee']);
            $table->foreignId('company_id')->nullable()->constrained('companies'); // only for role = company
            $table->string('name', 150);
            $table->string('email', 190)->unique();
            $table->string('mobile', 30)->default('');
            $table->string('password_hash');
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamp('created_at')->useCurrent();
        });

        // Every wallet movement. companies.wallet_balance is always the latest balance_after.
        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies');
            $table->enum('type', ['credit', 'debit']);
            $table->decimal('amount', 12, 2);
            $table->decimal('balance_after', 12, 2);
            $table->string('comment')->default('');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        // company_id NULL = available to all companies.
        // owner 'giftkoo' = created by super admin, 'company' = created by that company.
        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained('companies');
            $table->enum('owner', ['giftkoo', 'company'])->default('giftkoo');
            $table->string('name', 120);
            $table->string('subject', 200);
            $table->text('body');
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamp('created_at')->useCurrent();
        });

        // Giftkoo vouchers sent to employees. PIN is stored encrypted.
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->text('pin_enc');
            $table->foreignId('company_id')->nullable()->constrained('companies'); // NULL = sent directly by Giftkoo (no wallet)
            $table->string('batch_ref', 40)->default('')->index();                 // id of the send request (same for one bulk send)
            $table->string('recipient_name', 150)->default('');
            $table->string('recipient_email', 190);
            $table->decimal('amount', 12, 2);
            $table->decimal('balance', 12, 2);
            $table->string('occasion', 120)->default('');
            $table->text('message')->nullable();
            $table->unsignedBigInteger('template_id')->nullable();
            $table->enum('status', ['active', 'redeemed', 'cancelled'])->default('active');
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->unsignedBigInteger('claimed_by')->nullable()->index();          // not used any more (vouchers are not saved in an account)
            $table->string('email_status', 20)->default('pending');
            $table->date('expires_at');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('category', 120)->default('');
            $table->string('color', 10)->default('#7256df');
            $table->text('terms')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamp('created_at')->useCurrent();
        });

        // Brand voucher stock uploaded by super admin. Code and PIN are stored encrypted;
        // code_hash only exists to stop the same code being uploaded twice.
        Schema::create('brand_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained('brands');
            $table->decimal('amount', 12, 2);
            $table->text('code_enc');
            $table->text('pin_enc')->nullable();
            $table->char('code_hash', 64)->unique();
            $table->date('expires_at')->nullable();
            $table->enum('status', ['available', 'issued'])->default('available');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['brand_id', 'amount', 'status']);
        });

        // One row each time an employee converts Giftkoo voucher value into a brand voucher.
        Schema::create('redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_id')->constrained('vouchers');
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('brand_id')->constrained('brands');
            $table->foreignId('brand_code_id')->unique()->constrained('brand_codes');
            $table->decimal('amount', 12, 2);
            $table->string('email_status', 20)->default('pending');
            $table->timestamp('created_at')->useCurrent();
        });

        // Every email the system tried to send.
        // status: sent = accepted by the mail server, failed = mail error,
        //         not_sent = mail is not configured (body is kept so it can be read in the admin panel).
        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('to_email', 190);
            $table->string('subject');
            $table->mediumText('body')->nullable();
            $table->string('type', 30)->default('');
            $table->unsignedBigInteger('ref_id')->nullable();
            $table->enum('status', ['sent', 'failed', 'not_sent']);
            $table->string('error', 500)->default('');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['email_logs', 'redemptions', 'brand_codes', 'brands', 'vouchers', 'email_templates', 'wallet_transactions', 'users', 'companies'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
