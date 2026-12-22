<?php

namespace App\Admin;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Settings;

/**
 * Cuentas del equipo que juegan de verdad pero no cuentan en Estadísticas. A diferencia de is_test, el bot les escribe como a
 * cualquiera y siguen en los rankings.
 */
class StatisticsExclusions
{
    private const KEY = 'stats_excluded_users';

    public function __construct(private Settings $settings) {}

    /** @return int[] */
    public function ids(): array
    {
        return array_map('intval', (array) $this->settings->get(self::KEY, []));
    }

    public function has(User $user): bool
    {
        return in_array($user->id, $this->ids(), true);
    }

    /** @return bool si quedó afuera */
    public function toggle(User $user): bool
    {
        $out = ! $this->has($user);
        $ids = array_values(array_diff($this->ids(), [$user->id]));
        $this->settings->set(self::KEY, $out ? [...$ids, $user->id] : $ids);
        AuditLog::record($out ? 'user.stats_excluded' : 'user.stats_included', 'user', $user->id);

        return $out;
    }
}
