<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecentSearch extends Model
{
    protected $fillable = [
        'user_id',
        'visitor_id',
        'origin_city',
        'destination_city',
        'origin_address',
        'destination_address',
        'origin_place_id',
        'destination_place_id',
        'origin_lat',
        'origin_lng',
        'destination_lat',
        'destination_lng',
        'journey_date',
        'passengers',
        'vehicle_type',
        'results_count',
        'searched_at',
    ];

    protected function casts(): array
    {
        return [
            'journey_date' => 'date:Y-m-d',
            'origin_lat' => 'float',
            'origin_lng' => 'float',
            'destination_lat' => 'float',
            'destination_lng' => 'float',
            'passengers' => 'integer',
            'results_count' => 'integer',
            'searched_at' => 'datetime',
        ];
    }
}
