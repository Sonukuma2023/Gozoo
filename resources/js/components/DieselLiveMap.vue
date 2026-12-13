<script setup>
import { onMounted, ref, watch } from 'vue'
import { ExternalLink, MapPin, Navigation } from 'lucide-vue-next'
import { hasGoogleMapsKey, loadGoogleMaps } from '../utils/googleMaps'

const props = defineProps({
  driverLat: { type: Number, default: null },
  driverLng: { type: Number, default: null },
  deliveryLat: { type: Number, default: null },
  deliveryLng: { type: Number, default: null },
  deliveryAddress: { type: String, default: '' },
  driverName: { type: String, default: 'Driver' },
})

const mapContainer = ref(null)
const mapReady = ref(false)
const mapError = ref('')

let mapInstance = null
let driverMarker = null
let destMarker = null
let directionsRenderer = null

async function initOrUpdateMap() {
  if (!hasGoogleMapsKey() || !mapContainer.value) return
  if (props.driverLat == null && props.deliveryLat == null) return

  try {
    const maps = await loadGoogleMaps()
    const center = props.driverLat != null
      ? { lat: Number(props.driverLat), lng: Number(props.driverLng) }
      : { lat: Number(props.deliveryLat), lng: Number(props.deliveryLng) }

    if (!mapInstance) {
      const { Map } = await maps.importLibrary('maps')
      mapInstance = new Map(mapContainer.value, {
        center,
        zoom: 12,
        mapTypeControl: false,
        streetViewControl: false,
      })
      directionsRenderer = new maps.DirectionsRenderer({
        map: mapInstance,
        suppressMarkers: true,
      })
    }

    const { Marker } = await maps.importLibrary('marker')

    if (props.deliveryLat != null && props.deliveryLng != null) {
      const destPos = { lat: Number(props.deliveryLat), lng: Number(props.deliveryLng) }
      if (!destMarker) {
        destMarker = new Marker({
          position: destPos,
          map: mapInstance,
          title: props.deliveryAddress || 'Delivery Location',
          label: 'D',
        })
      } else {
        destMarker.setPosition(destPos)
      }
    }

    if (props.driverLat != null && props.driverLng != null) {
      const driverPos = { lat: Number(props.driverLat), lng: Number(props.driverLng) }
      if (!driverMarker) {
        driverMarker = new Marker({
          position: driverPos,
          map: mapInstance,
          title: `${props.driverName} (Live GPS)`,
          label: 'T',
        })
      } else {
        driverMarker.setPosition(driverPos)
      }
      mapInstance.panTo(driverPos)
    }

    if (props.driverLat != null && props.deliveryLat != null && directionsRenderer) {
      const { DirectionsService } = await maps.importLibrary('routes')
      const service = new DirectionsService()
      service.route(
        {
          origin: { lat: Number(props.driverLat), lng: Number(props.driverLng) },
          destination: { lat: Number(props.deliveryLat), lng: Number(props.deliveryLng) },
          travelMode: maps.TravelMode.DRIVING,
        },
        (result, status) => {
          if (status === 'OK' && result) {
            directionsRenderer.setDirections(result)
          }
        }
      )
    }

    mapReady.value = true
  } catch (err) {
    mapError.value = 'Map preview unavailable.'
  }
}

onMounted(initOrUpdateMap)
watch(() => [props.driverLat, props.driverLng, props.deliveryLat, props.deliveryLng], initOrUpdateMap)
</script>

<template>
  <div class="overflow-hidden rounded-2xl border border-sky-200 bg-sky-50/50">
    <div v-if="hasGoogleMapsKey() && (driverLat != null || deliveryLat != null)" ref="mapContainer" class="h-56 w-full" />
    <div v-else class="flex flex-col items-center justify-center gap-2 p-5 text-center text-xs text-slate-600">
      <Navigation class="h-6 w-6 text-sky-600" />
      <p class="font-semibold text-slate-800">
        {{ driverLat != null ? `Live GPS: ${Number(driverLat).toFixed(5)}, ${Number(driverLng).toFixed(5)}` : 'Waiting for driver live GPS signal...' }}
      </p>
      <p v-if="deliveryAddress" class="flex items-center gap-1 text-slate-500">
        <MapPin class="h-3.5 w-3.5 text-sky-600" />
        {{ deliveryAddress }}
      </p>
      <a
        v-if="driverLat != null && deliveryLat != null"
        :href="`https://www.google.com/maps/dir/?api=1&origin=${driverLat},${driverLng}&destination=${deliveryLat},${deliveryLng}`"
        target="_blank"
        rel="noopener noreferrer"
        class="inline-flex items-center gap-1 rounded-lg bg-sky-600 px-3 py-1.5 font-bold text-white hover:bg-sky-700"
      >
        Open Route in Google Maps
        <ExternalLink class="h-3.5 w-3.5" />
      </a>
    </div>
  </div>
</template>
