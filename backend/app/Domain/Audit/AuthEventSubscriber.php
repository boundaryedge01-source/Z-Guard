<?php

namespace App\Domain\Audit;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Events\Dispatcher;

/**
 * Login, login gagal, dan logout panel web (guard "web" perusahaan dan "owner" pusat).
 */
class AuthEventSubscriber
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handleLogin(Login $event): void
    {
        $this->audit->record('auth.login', context: ['guard' => $event->guard, 'remember' => $event->remember], actor: $event->user);
    }

    public function handleFailed(Failed $event): void
    {
        $identifier = $event->credentials['email'] ?? $event->credentials['nip'] ?? null;

        $this->audit->record('auth.login_failed', context: [
            'guard' => $event->guard,
            'identifier_hash' => $this->audit->identifierHash('login', is_string($identifier) ? $identifier : null),
            'known_account' => $event->user !== null,
        ], actor: $event->user);
    }

    public function handleLogout(Logout $event): void
    {
        if ($event->user !== null) {
            $this->audit->record('auth.logout', context: ['guard' => $event->guard], actor: $event->user);
        }
    }

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'handleLogin',
            Failed::class => 'handleFailed',
            Logout::class => 'handleLogout',
        ];
    }
}
