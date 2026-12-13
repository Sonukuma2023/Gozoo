<?php

namespace Database\Seeders;

use App\Models\VehicleMake;
use App\Models\VehicleModel;
use Illuminate\Database\Seeder;

class VehicleCatalogSeeder extends Seeder
{
    /**
     * Catalog of initial manufacturers and models grouped by vehicle type.
     *
     * @return array<string, array<string, array<int, string>>>
     */
    public static function catalog(): array
    {
        return [
            'car' => [
                'Maruti Suzuki' => ['Swift', 'Baleno', 'Dzire', 'Brezza', 'WagonR', 'Alto K10', 'Ertiga'],
                'Hyundai' => ['Grand i10 Nios', 'i20', 'Creta', 'Venue', 'Verna', 'Exter'],
                'Tata' => ['Nexon', 'Punch', 'Tiago', 'Altroz', 'Harrier', 'Safari'],
                'Mahindra' => ['Scorpio', 'Scorpio N', 'Thar', 'XUV 3XO', 'XUV700', 'Bolero'],
                'Honda' => ['City', 'Amaze', 'Elevate'],
                'Toyota' => ['Innova Crysta', 'Innova Hycross', 'Fortuner', 'Glanza', 'Urban Cruiser Taisor'],
                'Kia' => ['Seltos', 'Sonet', 'Carens'],
                'Renault' => ['Kwid', 'Triber', 'Kiger'],
                'Volkswagen' => ['Polo', 'Virtus', 'Taigun'],
                'Skoda' => ['Slavia', 'Kushaq', 'Octavia'],
            ],
            'bike' => [
                'Hero' => ['Splendor Plus', 'HF Deluxe', 'Glamour', 'Xtreme 125R', 'Xpulse 200'],
                'Honda' => ['Shine', 'SP 125', 'Unicorn', 'Hornet 2.0', 'Activa', 'Dio'],
                'Bajaj' => ['Pulsar 125', 'Pulsar NS200', 'Platina', 'Dominar 400', 'Avenger'],
                'TVS' => ['Apache RTR 160', 'Apache RTR 200', 'Raider 125', 'Jupiter', 'Ntorq'],
                'Royal Enfield' => ['Classic 350', 'Bullet 350', 'Hunter 350', 'Meteor 350', 'Himalayan'],
                'Yamaha' => ['FZ', 'R15', 'MT-15', 'Fascino', 'Aerox 155'],
                'Suzuki' => ['Access 125', 'Gixxer', 'Burgman Street'],
                'KTM' => ['Duke 200', 'Duke 250', 'RC 200'],
                'Ather' => ['450X', '450S', 'Rizta'],
                'Ola Electric' => ['S1 Pro', 'S1 Air', 'S1 X'],
            ],
            'minitruck' => [
                'Tata' => ['Ace', 'Ace Gold', 'Intra V10', 'Intra V20', 'Intra V30', 'Yodha'],
                'Mahindra' => ['Jeeto', 'Supro', 'Bolero Pik-Up'],
                'Ashok Leyland' => ['Dost', 'Bada Dost', 'Partner'],
                'Eicher' => ['Pro 2049', 'Pro 2059'],
                'Piaggio' => ['Ape Xtra', 'Ape Xtra LDX'],
                'Maruti Suzuki' => ['Super Carry', 'Eeco Cargo'],
            ],
            'bigtruck' => [
                'Tata' => ['Signa', 'Prima', 'LPT', 'Ultra'],
                'Ashok Leyland' => ['1920', '2820', '3520', '4220'],
                'BharatBenz' => ['1617R', '1923C', '2823C', '3528C'],
                'Eicher' => ['Pro 3015', 'Pro 6028', 'Pro 6042'],
                'Volvo' => ['FM', 'FH'],
                'Scania' => ['P Series', 'G Series', 'R Series'],
                'Mahindra' => ['Blazo X', 'Furio 17'],
            ],
        ];
    }

    public function run(): void
    {
        foreach (self::catalog() as $vehicleType => $makes) {
            foreach ($makes as $makeName => $models) {
                $make = VehicleMake::firstOrCreate(
                    [
                        'vehicle_type' => $vehicleType,
                        'name' => $makeName,
                    ],
                    [
                        'status' => VehicleMake::STATUS_ACTIVE,
                    ]
                );

                foreach ($models as $modelName) {
                    VehicleModel::firstOrCreate(
                        [
                            'vehicle_make_id' => $make->id,
                            'vehicle_type' => $vehicleType,
                            'name' => $modelName,
                        ],
                        [
                            'status' => VehicleModel::STATUS_ACTIVE,
                        ]
                    );
                }
            }
        }
    }
}
