<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicle extends Model
{
    public const TYPES = ['car', 'bike', 'minitruck', 'bigtruck'];

    public const LEGACY_TYPE_ALIASES = [
        'bicycle' => 'bike',
    ];

    public const FUEL_TYPES_BY_VEHICLE = [
        'car' => ['Petrol', 'Diesel', 'CNG', 'Electric', 'Hybrid'],
        'bike' => ['Petrol', 'Electric'],
        'minitruck' => ['Diesel', 'Petrol', 'CNG', 'Electric'],
        'bigtruck' => ['Diesel', 'CNG', 'Electric'],
    ];

    public const BIKE_TYPES = ['Commuter', 'Sports', 'Cruiser', 'Scooter', 'Electric'];

    public const MINI_TRUCK_BODY_TYPES = ['Open', 'Closed', 'Container'];

    public const BIG_TRUCK_BODY_TYPES = ['Container', 'Trailer', 'Open', 'Flatbed', 'Tanker'];

    public const COLORS = [
        'White',
        'Silver',
        'Black',
        'Grey',
        'Red',
        'Blue',
        'Brown',
        'Green',
        'Yellow',
        'Orange',
        'Beige',
        'Other',
    ];

    protected $fillable = [
        'user_id',
        'vehicle_type',
        'vehicle_make_id',
        'vehicle_model_id',
        'make',
        'custom_make',
        'model',
        'custom_model',
        'year',
        'color',
        'fuel_type',
        'plate_number',
        'seats',
        'total_seats',
        'available_passenger_seats',
        'bike_type',
        'engine_capacity',
        'body_type',
        'number_of_wheels',
        'axle_count',
        'gross_vehicle_weight',
        'load_capacity',
        'rc_document',
        'vehicle_image',
        'additional_details',
        'is_primary',
    ];

    protected $appends = [
        'manufacturing_year',
        'vehicle_color',
        'registration_number',
        'vehicle_image_url',
        'has_rc_document',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'seats' => 'integer',
            'total_seats' => 'integer',
            'available_passenger_seats' => 'integer',
            'engine_capacity' => 'integer',
            'number_of_wheels' => 'integer',
            'axle_count' => 'integer',
            'gross_vehicle_weight' => 'integer',
            'load_capacity' => 'integer',
            'additional_details' => 'array',
            'is_primary' => 'boolean',
        ];
    }

    public static function normalizeType(?string $type): string
    {
        $clean = strtolower(trim((string) $type));
        if (isset(self::LEGACY_TYPE_ALIASES[$clean])) {
            return self::LEGACY_TYPE_ALIASES[$clean];
        }

        return $clean !== '' ? $clean : 'car';
    }

    public static function isCargoType(?string $type): bool
    {
        return in_array(self::normalizeType($type), ['minitruck', 'bigtruck'], true);
    }

    protected function manufacturingYear(): Attribute
    {
        return Attribute::get(fn () => $this->year);
    }

    protected function vehicleColor(): Attribute
    {
        return Attribute::get(fn () => $this->color);
    }

    protected function registrationNumber(): Attribute
    {
        return Attribute::get(fn () => $this->plate_number);
    }

    protected function vehicleImageUrl(): Attribute
    {
        return Attribute::get(
            fn () => $this->vehicle_image ? "/api/vehicles/{$this->id}/image" : null
        );
    }

    protected function hasRcDocument(): Attribute
    {
        return Attribute::get(fn () => (bool) $this->rc_document);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vehicleMake(): BelongsTo
    {
        return $this->belongsTo(VehicleMake::class, 'vehicle_make_id');
    }

    public function vehicleModel(): BelongsTo
    {
        return $this->belongsTo(VehicleModel::class, 'vehicle_model_id');
    }

    public function rides(): HasMany
    {
        return $this->hasMany(Ride::class);
    }
}
