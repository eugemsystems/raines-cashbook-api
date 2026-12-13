<?php

namespace App\Services;

use App\Models\IpAllowlistEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Restricts the admin panel to specific networks (build plan Section 6.7).
 * Deliberately fail-open: with no entries, isAllowed() lets everyone
 * through — see EnsureIpIsAllowlisted for the `super-admin`/`level1`
 * break-glass exemption that applies regardless of this table's contents.
 */
class IpAllowlistService
{
    public function __construct(private readonly AuditLogService $auditLog) {}

    /**
     * @return Collection<int, IpAllowlistEntry>
     */
    public function list(bool $onlyTrashed = false): Collection
    {
        return IpAllowlistEntry::query()
            ->when($onlyTrashed, fn ($query) => $query->onlyTrashed())
            ->latest()
            ->get();
    }

    public function isEnforced(): bool
    {
        return IpAllowlistEntry::query()->exists();
    }

    public function isAllowed(string $ip): bool
    {
        if (! $this->isEnforced()) {
            return true;
        }

        return $this->list()->contains(fn (IpAllowlistEntry $entry): bool => $this->matches($ip, $entry->cidr));
    }

    public function add(User $admin, string $cidr, ?string $label): IpAllowlistEntry
    {
        if (! $this->isValidCidr($cidr)) {
            throw ValidationException::withMessages([
                'cidr' => ['Enter a valid IP address or CIDR range, e.g. 203.0.113.4 or 203.0.113.0/24.'],
            ]);
        }

        $entry = IpAllowlistEntry::create([
            'cidr' => $cidr,
            'label' => $label,
            'created_by_id' => $admin->id,
        ]);

        $this->auditLog->record('admin.ip_allowlist.added', $admin, null, ['cidr' => $cidr, 'label' => $label]);

        return $entry;
    }

    public function remove(User $admin, IpAllowlistEntry $entry): void
    {
        $this->auditLog->record('admin.ip_allowlist.removed', $admin, null, ['cidr' => $entry->cidr, 'label' => $entry->label]);

        $entry->delete();
    }

    public function restore(User $admin, IpAllowlistEntry $entry): void
    {
        $entry->restore();

        $this->auditLog->record('admin.ip_allowlist.restored', $admin, null, ['cidr' => $entry->cidr, 'label' => $entry->label]);
    }

    private function isValidCidr(string $cidr): bool
    {
        if (! str_contains($cidr, '/')) {
            return filter_var($cidr, FILTER_VALIDATE_IP) !== false;
        }

        [$subnet, $bits] = explode('/', $cidr, 2);

        if (filter_var($subnet, FILTER_VALIDATE_IP) === false || ! ctype_digit($bits)) {
            return false;
        }

        $maxBits = str_contains($subnet, ':') ? 128 : 32;

        return (int) $bits <= $maxBits;
    }

    private function matches(string $ip, string $cidr): bool
    {
        if (! str_contains($cidr, '/')) {
            return $ip === $cidr;
        }

        [$subnet, $bits] = explode('/', $cidr, 2);
        $bits = (int) $bits;

        $ipBinary = @inet_pton($ip);
        $subnetBinary = @inet_pton($subnet);

        if ($ipBinary === false || $subnetBinary === false || strlen($ipBinary) !== strlen($subnetBinary)) {
            return false;
        }

        $fullBytes = intdiv($bits, 8);
        $remainderBits = $bits % 8;

        if ($fullBytes > 0 && substr($ipBinary, 0, $fullBytes) !== substr($subnetBinary, 0, $fullBytes)) {
            return false;
        }

        if ($remainderBits === 0) {
            return true;
        }

        $mask = (~(0xFF >> $remainderBits)) & 0xFF;

        return (ord($ipBinary[$fullBytes]) & $mask) === (ord($subnetBinary[$fullBytes]) & $mask);
    }
}
