<?php

namespace LaveroAdmin\Admin\ActivityLog;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ActivityLogService
{
    protected const SENSITIVE_KEY_FRAGMENTS = [
        'password',
        'passwd',
        'pwd',
        'secret',
        'token',
        'api_key',
        'apikey',
        'authorization',
        'cookie',
        'cvv',
        'cvc',
        'credit_card',
        'card_number',
        'private_key',
    ];

    /**
     * Resolve the configured Activity model instance if available.
     */
    protected function resolveActivityModel(): ?object
    {
        $modelClass = config('activitylog.activity_model');

        if (is_string($modelClass) && $modelClass !== '' && class_exists($modelClass)) {
            try {
                return new $modelClass();
            } catch (Throwable) {
                return null;
            }
        }

        return null;
    }

    /**
     * Get database connection name (supports v5 activity_model and v4 config).
     */
    public function getConnection(): ?string
    {
        $model = $this->resolveActivityModel();
        if ($model && method_exists($model, 'getConnectionName')) {
            $connection = $model->getConnectionName();
            if ($connection) {
                return $connection;
            }
        }

        return config('activitylog.database_connection') ?: null;
    }

    /**
     * Get table name (supports v5 activity_model and v4 config).
     */
    public function getTable(): string
    {
        $model = $this->resolveActivityModel();
        if ($model && method_exists($model, 'getTable')) {
            $table = $model->getTable();
            if (is_string($table) && $table !== '') {
                return $table;
            }
        }

        return config('activitylog.table_name', 'activity_log');
    }

    /**
     * Get a fresh query builder for the activity log table.
     */
    protected function query(): Builder
    {
        return DB::connection($this->getConnection())->table($this->getTable());
    }

    /**
     * Check if table exists.
     */
    public function isInstalled(): bool
    {
        try {
            return Schema::connection($this->getConnection())->hasTable($this->getTable());
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Decode a JSON column safely into an array.
     */
    protected function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (!is_string($value) || $value === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Redact sensitive keys recursively before displaying activity payloads.
     */
    protected function sanitizeData(array $data): array
    {
        if (class_exists(\LaveroAdmin\Admin\Support\SensitiveDataRedactor::class)) {
            return \LaveroAdmin\Admin\Support\SensitiveDataRedactor::redactArray($data, self::SENSITIVE_KEY_FRAGMENTS);
        }

        $result = [];

        foreach ($data as $key => $value) {
            $lower = strtolower((string) $key);
            $isSensitive = false;

            foreach (self::SENSITIVE_KEY_FRAGMENTS as $fragment) {
                if (str_contains($lower, $fragment)) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($isSensitive) {
                $result[$key] = '[REDACTED]';
                continue;
            }

            $result[$key] = is_array($value) ? $this->sanitizeData($value) : $value;
        }

        return $result;
    }

    /**
     * Format a field value for diff display.
     */
    protected function formatDiffValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
        }

        return (string) $value;
    }

    /**
     * Get summary statistics.
     */
    public function getStats(): array
    {
        if (!$this->isInstalled()) {
            return [
                'total'     => 0,
                'today'     => 0,
                'created'   => 0,
                'updated'   => 0,
                'deleted'   => 0,
                'installed' => false,
            ];
        }

        $today = Carbon::today();

        return [
            'total'     => $this->query()->count(),
            'today'     => $this->query()->where('created_at', '>=', $today)->count(),
            'created'   => $this->query()->where('event', 'created')->count(),
            'updated'   => $this->query()->where('event', 'updated')->count(),
            'deleted'   => $this->query()->where('event', 'deleted')->count(),
            'installed' => true,
        ];
    }

    /**
     * Get activities list.
     */
    public function getActivities(array $filters = [], int $limit = 50): array
    {
        if (!$this->isInstalled()) {
            return [];
        }

        $query = $this->query()->orderByDesc('id');

        if (!empty($filters['event'])) {
            $query->where('event', $filters['event']);
        }

        if (!empty($filters['subject_type'])) {
            $query->where('subject_type', 'like', '%'.$filters['subject_type'].'%');
        }

        $rows = $query->limit($limit)->get();

        $list = [];
        foreach ($rows as $row) {
            $attributeChanges = property_exists($row, 'attribute_changes')
                ? $this->decodeJson($row->attribute_changes)
                : [];
            $properties = property_exists($row, 'properties')
                ? $this->decodeJson($row->properties)
                : [];

            $old = $attributeChanges['old'] ?? $properties['old'] ?? [];
            $attributes = $attributeChanges['attributes'] ?? $properties['attributes'] ?? [];
            $hasDiff = !empty($old) || !empty($attributes) || !empty($properties);

            $subjectShort = $row->subject_type ? class_basename($row->subject_type) : '-';
            $causerShort = $row->causer_type ? class_basename($row->causer_type) : '-';

            $list[] = [
                'id'            => $row->id,
                'log_name'      => $row->log_name ?: 'default',
                'description'   => $row->description,
                'subject_type'  => $row->subject_type,
                'subject_short' => $subjectShort,
                'subject_id'    => $row->subject_id,
                'causer_type'   => $row->causer_type,
                'causer_short'  => $causerShort,
                'causer_id'     => $row->causer_id,
                'event'         => $row->event ?: 'custom',
                'has_diff'      => $hasDiff,
                'created_at'    => $row->created_at,
                'age'           => $row->created_at ? Carbon::parse($row->created_at)->diffForHumans() : '-',
            ];
        }

        return $list;
    }

    /**
     * Get activity details with field-by-field diff.
     */
    public function getActivityDetail(mixed $id): ?array
    {
        if (!$this->isInstalled() || empty($id)) {
            return null;
        }

        $row = $this->query()->where('id', $id)->first();
        if (!$row) {
            return null;
        }

        $attributeChanges = property_exists($row, 'attribute_changes')
            ? $this->decodeJson($row->attribute_changes)
            : [];
        $properties = property_exists($row, 'properties')
            ? $this->decodeJson($row->properties)
            : [];

        $sanitizedChanges = $this->sanitizeData($attributeChanges);
        $sanitizedProperties = $this->sanitizeData($properties);

        $old = $sanitizedChanges['old'] ?? $sanitizedProperties['old'] ?? [];
        $attributes = $sanitizedChanges['attributes'] ?? $sanitizedProperties['attributes'] ?? [];

        if (!is_array($old)) {
            $old = [];
        }
        if (!is_array($attributes)) {
            $attributes = [];
        }

        // Build diff map
        $keys = array_unique(array_merge(array_keys($old), array_keys($attributes)));
        $diff = [];

        foreach ($keys as $key) {
            $oldVal = $old[$key] ?? null;
            $newVal = $attributes[$key] ?? null;

            if ($oldVal === $newVal && !empty($old)) {
                continue;
            }

            $diff[] = [
                'field' => (string) $key,
                'old'   => $this->formatDiffValue($oldVal),
                'new'   => $this->formatDiffValue($newVal),
            ];
        }

        if (!empty($sanitizedChanges) && !empty($sanitizedProperties)) {
            $rawPayload = [
                'attribute_changes' => $sanitizedChanges,
                'properties'        => $sanitizedProperties,
            ];
        } elseif (!empty($sanitizedChanges)) {
            $rawPayload = $sanitizedChanges;
        } else {
            $rawPayload = $sanitizedProperties;
        }

        return [
            'id'           => $row->id,
            'description'  => $row->description,
            'subject_type' => $row->subject_type,
            'subject_id'   => $row->subject_id,
            'causer_id'    => $row->causer_id,
            'event'        => $row->event,
            'created_at'   => $row->created_at,
            'diff'         => $diff,
            'raw'          => json_encode($rawPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
    }

    /**
     * Clean old activity log records.
     */
    public function cleanOld(int $days = 30): string
    {
        $days = max(1, $days);

        Artisan::call('activitylog:clean', [
            '--days'  => $days,
            '--force' => true,
        ]);

        return trim(Artisan::output());
    }
}
