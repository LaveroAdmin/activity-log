# Activity Log & Audit Trail for LaveroAdmin

Eloquent models audit trail and activity history extension for LaveroAdmin based on [Spatie Laravel Activitylog](https://github.com/spatie/laravel-activitylog) (`^4.0` and `^5.0`).

## Installation

```bash
composer require laveroadmin/activity-log
```

Publish Spatie Activitylog migration:

```bash
php artisan vendor:publish --provider="Spatie\Activitylog\ActivitylogServiceProvider" --tag="activitylog-migrations"
php artisan migrate
```

Import menu item and permissions:

```bash
php artisan admin:import activity-log
```

## Model Setup

### Spatie Laravel Activitylog v5 (PHP >= 8.4, Laravel >= 12)

Use `Spatie\Activitylog\Models\Concerns\LogsActivity` (or `HasActivity` on models that both cause and log activity):

```php
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Post extends Model
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
```

### Spatie Laravel Activitylog v4 (PHP >= 8.1, Laravel 10–11)

Use `Spatie\Activitylog\Traits\LogsActivity` and `Spatie\Activitylog\LogOptions`.

## Features

- **Audit Trail Dashboard**: View `created`, `updated`, `deleted`, and `restored` model events across your application.
- **Visual Diff Viewer**: Field-by-field comparison reading `attribute_changes` (v5) and `properties` (v4/custom properties) with sensitive key redaction.
- **Custom Model/Table Support**: Resolves table and database connection from `activitylog.activity_model` (v5) or legacy `activitylog.table_name` (v4).
- **Filter & Search**: Filter activity records by event type and subject model class.
- **Automated Cleanup**: Purge outdated logs older than 30 days via `activitylog:clean --force`.

## Publishing

Publish extension resources safely for customization:

```bash
php artisan admin:publish activity-log
php artisan vendor:publish --tag=lavero-admin-activity-log-views
php artisan vendor:publish --tag=lavero-admin-activity-log-lang
```

## License

The MIT License (MIT).
