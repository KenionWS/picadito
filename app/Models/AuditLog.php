<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    protected $table = 'audit_log';

    const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['diff' => 'array'];

    public function admin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'admin_user_id');
    }

    /** Registra un cambio hecho desde el admin. */
    public static function record(string $action, string $entity, int|string $entityId, ?array $diff = null): self
    {
        return static::create([
            'admin_user_id' => auth('admin')->id() ?? 0,
            'action' => $action,
            'entity' => $entity,
            'entity_id' => (string) $entityId,
            'diff' => $diff,
        ]);
    }
}
