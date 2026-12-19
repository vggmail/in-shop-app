<?php

use App\Authorization\RolePermissionSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5: staff profiles, attendance, leaves, holidays, extra duty and salary.
 * Additive: new tables and four new permissions. Login accounts (users) are not changed;
 * a staff profile can point to one. Safe to re-run.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->table('hr_settings', function (Blueprint $table) {
            $table->decimal('standard_hours', 4, 2)->default(8);
            $table->decimal('overtime_multiplier', 4, 2)->default(1);
            $table->unsignedSmallInteger('overtime_after_minutes')->default(30);
            $table->unsignedSmallInteger('late_after_minutes')->default(10);
        });
        if (DB::table('hr_settings')->doesntExist()) {
            DB::table('hr_settings')->insert(['created_at' => now(), 'updated_at' => now()]); // the defaults above
        }

        $this->table('employees', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->unique(); // login account, if any
            $table->string('name');
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('emergency_contact', 100)->nullable();
            $table->string('designation', 100)->nullable();
            $table->string('department', 100)->nullable();
            $table->date('joined_on');
            $table->date('left_on')->nullable(); // last working day
            $table->string('salary_type', 10)->default('Monthly'); // Monthly, Daily, Hourly
            $table->decimal('basic_salary', 12, 2)->default(0); // per month, day or hour
            $table->decimal('daily_hours', 4, 2)->nullable(); // null = the cafe's standard hours
            $table->decimal('overtime_rate', 10, 2)->nullable(); // per hour; null = worked out from the salary
            $table->time('shift_start')->nullable();
            $table->time('shift_end')->nullable();
            $table->unsignedTinyInteger('weekly_off')->nullable(); // 0 Sunday ... 6 Saturday
            $table->string('status', 10)->default('Active')->index(); // Active, Inactive
        });

        $this->table('leave_types', function (Blueprint $table) {
            $table->string('name', 60)->unique();
            $table->boolean('is_paid')->default(true);
            $table->unsignedSmallInteger('days_per_year')->nullable(); // null = no limit
            $table->boolean('is_active')->default(true);
        });
        if (DB::table('leave_types')->doesntExist()) {
            foreach ([['Casual leave', true, 12], ['Sick leave', true, 6], ['Unpaid leave', false, null]] as [$name, $paid, $days]) {
                DB::table('leave_types')->insert(['name' => $name, 'is_paid' => $paid, 'days_per_year' => $days, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        $this->table('holidays', function (Blueprint $table) {
            $table->date('date')->unique();
            $table->string('name', 100);
        });

        $this->table('leave_requests', function (Blueprint $table) {
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('leave_type_id')->constrained('leave_types')->restrictOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->unsignedSmallInteger('days'); // working days only
            $table->string('reason', 500)->nullable();
            $table->string('status', 10)->default('Pending')->index(); // Pending, Approved, Rejected, Cancelled
            $table->string('decision_note', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->index(['employee_id', 'from_date']);
        });

        $this->table('staff_attendances', function (Blueprint $table) {
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('date')->index();
            $table->string('status', 10); // Present, Half day, Absent, Leave
            $table->boolean('is_late')->default(false);
            $table->time('check_in')->nullable();
            $table->time('check_out')->nullable(); // earlier than check_in = after midnight
            $table->unsignedSmallInteger('worked_minutes')->nullable();
            $table->unsignedSmallInteger('overtime_minutes')->default(0);
            $table->boolean('overtime_manual')->default(false);
            $table->foreignId('leave_request_id')->nullable()->constrained('leave_requests')->restrictOnDelete();
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('marked_by')->nullable();
            $table->unique(['employee_id', 'date']);
        });

        $this->table('extra_duties', function (Blueprint $table) {
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('date');
            $table->string('reason', 255);
            $table->decimal('hours', 5, 2);
            $table->decimal('rate', 10, 2); // per hour
            $table->decimal('amount', 12, 2);
            $table->string('status', 10)->default('Assigned'); // Assigned, Done, Cancelled; only Done is paid
            $table->unsignedBigInteger('created_by')->nullable();
            $table->index(['employee_id', 'date']);
        });

        $this->table('salary_slips', function (Blueprint $table) {
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->char('month', 7)->index(); // 2026-12
            $table->decimal('gross', 12, 2);
            $table->decimal('net', 12, 2);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->string('status', 15)->default('Unpaid'); // Unpaid, Partly paid, Paid
            $table->json('breakdown'); // everything the amounts were worked out from, as it was on approval
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unique(['employee_id', 'month']);
        });

        $this->table('salary_adjustments', function (Blueprint $table) {
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->char('month', 7);
            $table->string('type', 10); // Bonus, Deduction, Advance
            $table->decimal('amount', 12, 2);
            $table->string('note', 255)->nullable();
            $table->foreignId('carried_from_slip_id')->nullable()->constrained('salary_slips')->restrictOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->index(['employee_id', 'month']);
        });

        $this->table('salary_payments', function (Blueprint $table) {
            $table->foreignId('salary_slip_id')->nullable()->constrained('salary_slips')->nullOnDelete(); // null: removed payment of a reopened month
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('paid_on')->index();
            $table->string('method', 30);
            $table->string('reference', 100)->nullable();
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->softDeletes();
        });

        RolePermissionSync::run();
    }

    private function table(string $name, \Closure $columns): void
    {
        if (! Schema::hasTable($name)) {
            Schema::create($name, function (Blueprint $table) use ($columns) {
                $table->id();
                $columns($table);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach (['salary_payments', 'salary_adjustments', 'salary_slips', 'extra_duties', 'staff_attendances', 'leave_requests', 'holidays', 'leave_types', 'employees', 'hr_settings'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
