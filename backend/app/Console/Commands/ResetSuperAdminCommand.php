<?php

namespace App\Console\Commands;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Support\Facades\Validator;
use App\Models\Role;

class ResetSuperAdminCommand extends Command
{
    protected $signature = 'alektra:reset-super-admin
        {--new-email= : New Super Admin login email}
        {--password= : Temporary password (omit to enter it securely at the prompt)}
        {--old-email=admin@alektra.com.bd : Existing Super Admin email to migrate from}
        {--role=super-admin : Super Admin role name}';

    protected $description = 'Safely update/reset the Super Admin login (email + hashed password), ensuring role, active status and verified email. CLI only.';

    public function handle(): int
    {
        $newEmail = strtolower(trim((string) $this->option('new-email')));
        $password = (string) ($this->option('password') ?: $this->secret('Temporary password'));
        $oldEmail = strtolower(trim((string) $this->option('old-email')));
        $roleName = trim((string) $this->option('role')) ?: 'super-admin';

        if ($newEmail === '' || $password === '') {
            $this->error('--new-email and a temporary password are required.');

            return self::FAILURE;
        }

        $validator = Validator::make(
            ['email' => $newEmail, 'password' => $password],
            [
                'email' => ['required', 'email:rfc'],
                'password' => ['required', 'string', PasswordRule::min(8)->letters()->numbers()],
            ]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
        if (! $role) {
            $this->error("Role '{$roleName}' (guard: web) not found. Run the role seeder first.");

            return self::FAILURE;
        }

        return DB::transaction(function () use ($newEmail, $password, $oldEmail, $roleName): int {
            $target = User::withTrashed()->whereRaw('LOWER(email) = ?', [$newEmail])->first();
            $legacy = User::withTrashed()->whereRaw('LOWER(email) = ?', [$oldEmail])->first();

            // Decide which account becomes the active Super Admin.
            $user = $target ?? $legacy;

            if (! $user) {
                $this->error("No account found for --new-email ({$newEmail}) or --old-email ({$oldEmail}). Aborting to avoid creating an unscoped admin.");

                return self::FAILURE;
            }

            if (! $user->organization_id) {
                $this->error('The selected account has no organization. Aborting to avoid creating an unscoped administrator.');

                return self::FAILURE;
            }

            $this->line('Existing account status (before update):');
            $this->reportUser($legacy, 'old-email');
            if ($target && (! $legacy || $target->id !== $legacy->id)) {
                $this->reportUser($target, 'new-email');
            }

            $originalEmail = $user->email;

            // If new-email already exists on a DIFFERENT row than legacy, keep new-email row
            // and safely deactivate the legacy row (no destructive delete).
            if ($target && $legacy && $target->id !== $legacy->id) {
                $legacy->is_active = false;
                if (method_exists($legacy, 'save')) {
                    $legacy->save();
                }
                $this->warn("Duplicate detected. Kept '{$target->email}' (id={$target->id}); deactivated legacy '{$legacy->email}' (id={$legacy->id}).");
                $user = $target;
            }

            if ($user->trashed()) {
                $user->restore();
                $this->warn("Restored soft-deleted account id={$user->id}.");
            }

            $user->email = $newEmail;
            // Cast 'password' => 'hashed' hashes on set; assign plain, never store/log it.
            $user->password = $password;
            $user->is_active = true;
            $user->email_verified_at = $user->email_verified_at ?? now();
            $user->save();

            if (! $user->hasRole($roleName)) {
                $user->assignRole($roleName);
                $this->line("Assigned '{$roleName}' role.");
            }

            AuditLog::create([
                'organization_id' => $user->organization_id,
                'user_id' => $user->id,
                'event' => 'core.user.super_admin_reset',
                'auditable_type' => User::class,
                'auditable_id' => $user->id,
                'module' => 'core',
                'description' => "Super Admin login reset via CLI (email {$originalEmail} -> {$newEmail}; password reset).",
                'ip_address' => 'cli',
                'user_agent' => 'artisan:alektra:reset-super-admin',
            ]);

            $this->info('Super Admin updated successfully:');
            $this->reportUser($user->fresh(), 'active');
            $this->line('Password was hashed via the model cast. Plain password is not stored or logged.');

            return self::SUCCESS;
        });
    }

    private function reportUser(?User $user, string $label): void
    {
        if (! $user) {
            $this->line("  [{$label}] not found");

            return;
        }

        $roles = $user->getRoleNames()->implode(', ') ?: 'none';
        $this->line(sprintf(
            '  [%s] id=%d email=%s active=%s verified=%s trashed=%s roles=%s',
            $label,
            $user->id,
            $user->email,
            $user->is_active ? 'yes' : 'no',
            $user->email_verified_at ? 'yes' : 'no',
            $user->trashed() ? 'yes' : 'no',
            $roles
        ));
    }
}
