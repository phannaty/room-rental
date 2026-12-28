<?php

namespace App\Support;

use App\Models\Account;
use App\Models\Membership;
use Closure;
use RuntimeException;

/**
 * The landlord business this request (or job) is working for.
 * Bound as "scoped", so it never carries over to another request.
 */
class CurrentAccount
{
    private ?Account $account = null;

    private ?Membership $membership = null;

    public function set(Account $account, ?Membership $membership = null): void
    {
        $this->account = $account;
        $this->membership = $membership;
    }

    public function clear(): void
    {
        $this->account = $this->membership = null;
    }

    public function account(): ?Account
    {
        return $this->account;
    }

    public function membership(): ?Membership
    {
        return $this->membership;
    }

    /** Fails loudly when no account is set, rather than returning every landlord's rows. */
    public function id(): int
    {
        return $this->account?->id
            ?? throw new RuntimeException('No current account is set. Use CurrentAccount::run() in jobs and commands.');
    }

    /** Do some work as one account, then put back whatever was set before. */
    public function run(Account $account, Closure $work): mixed
    {
        [$oldAccount, $oldMembership] = [$this->account, $this->membership];
        $this->set($account);

        try {
            return $work();
        } finally {
            $this->account = $oldAccount;
            $this->membership = $oldMembership;
        }
    }
}
