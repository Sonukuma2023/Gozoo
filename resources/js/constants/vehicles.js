export const DRIVER_VEHICLE_TYPES = [
  {
    value: 'car',
    label: 'Car',
    tagline: 'City-to-city rides',
    seatLabel: 'Passengers',
    mode: 'passenger',
  },
  {
    value: 'bike',
    label: 'Bike',
    tagline: 'Motorcycle & scooter rides',
    seatLabel: 'Pillion',
    mode: 'passenger',
  },
  {
    value: 'minitruck',
    label: 'Mini Truck',
    tagline: 'Light cargo & shifting',
    seatLabel: 'Crew seats',
    mode: 'cargo',
  },
  {
    value: 'bigtruck',
    label: 'Big Truck',
    tagline: 'Heavy freight & haul',
    seatLabel: 'Crew seats',
    mode: 'cargo',
  },
]

export function normalizeVehicleType(type) {
  if (type === 'bicycle') return 'bike'
  return type || 'car'
}

export function isCargoVehicleType(type) {
  const normalized = normalizeVehicleType(type)
  return normalized === 'minitruck' || normalized === 'bigtruck'
}

export function formatVehicleType(type) {
  const normalized = normalizeVehicleType(type)
  const match = DRIVER_VEHICLE_TYPES.find((item) => item.value === normalized)
  return match ? match.label : 'Car'
}

export function vehicleTypeBadgeClasses(type) {
  const normalized = normalizeVehicleType(type)
  switch (normalized) {
    case 'bike':
      return 'bg-emerald-100 text-emerald-800 border-emerald-200'
    case 'minitruck':
      return 'bg-amber-100 text-amber-800 border-amber-200'
    case 'bigtruck':
      return 'bg-violet-100 text-violet-800 border-violet-200'
    case 'car':
    default:
      return 'bg-sky-100 text-sky-800 border-sky-200'
  }
}
