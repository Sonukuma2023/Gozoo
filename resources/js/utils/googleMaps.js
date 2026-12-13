let googleMapsLoadPromise = null
let googleAuthErrorMessage = ''
let loadedApiKey = ''
const suggestionCache = new Map()
const placeDetailsCache = new Map()

export function getGoogleMapsApiKey() {
  if (typeof document !== 'undefined') {
    const metaKey = document
      .querySelector('meta[name="google-maps-api-key"]')
      ?.getAttribute('content')
      ?.trim()
    if (metaKey) {
      return metaKey
    }
  }
  return import.meta.env.VITE_GOOGLE_MAPS_API_KEY?.trim() || ''
}

export function hasGoogleMapsKey() {
  return Boolean(getGoogleMapsApiKey())
}

function extractErrorText(err) {
  if (!err) return ''
  if (typeof err === 'string') return err
  const parts = [err.message, err.code, err.status, err.endpoint].filter(Boolean)
  return parts.join(' ').trim() || String(err)
}

export function getGoogleMapsErrorMessage(err) {
  if (googleAuthErrorMessage) {
    return googleAuthErrorMessage
  }

  const raw = extractErrorText(err)
  const lower = raw.toLowerCase()

  if (
    lower.includes('missing') ||
    lower.includes('not configured')
  ) {
    return 'Google Maps API key is not configured. Set VITE_GOOGLE_MAPS_API_KEY in .env and restart Vite.'
  }

  if (
    lower.includes('billingnotenabled') ||
    lower.includes('billing')
  ) {
    return 'Google Cloud billing is not enabled for this Google Maps API key. Enable Billing in Google Cloud Console.'
  }

  if (lower.includes('referernotallowed')) {
    const origin = typeof window !== 'undefined' ? `${window.location.origin}/*` : 'your site URL'
    return `This URL/referrer is blocked by your Google Maps API key restrictions. Add ${origin} to HTTP referrers in Google Cloud Console.`
  }

  if (
    lower.includes('permission_denied') ||
    lower.includes('permission denied') ||
    lower.includes('access_denied') ||
    lower.includes('request_denied') ||
    lower.includes('legacyapinotactivated') ||
    lower.includes('apinotactivated') ||
    lower.includes('apitargetblocked') ||
    lower.includes('caller does not have permission') ||
    lower.includes('has not been used') ||
    lower.includes('not enabled') ||
    lower.includes('api key') ||
    lower.includes('403')
  ) {
    return 'Google Places API permission denied. Enable "Places API (New)" and "Maps JavaScript API" in Google Cloud Console, allow them under API key restrictions, and enable Billing.'
  }

  if (lower.includes('over_query_limit') || lower.includes('quota') || lower.includes('resource_exhausted') || lower.includes('429')) {
    return 'Google Places daily quota limit reached for your API project. Link/verify Billing or raise the AutocompletePlacesRequestPerDayPerProject quota in Google Cloud Console.'
  }

  if (typeof navigator !== 'undefined' && navigator.onLine === false) {
    return 'You appear to be offline. Please check your internet connection and try again.'
  }

  if (raw) {
    return `Google Maps location lookup failed: ${raw}`
  }

  return 'Unable to fetch location suggestions from Google Maps. Please check your internet connection or API key.'
}

export function loadGoogleMaps() {
  const apiKey = getGoogleMapsApiKey()

  if (!apiKey || typeof window === 'undefined') {
    return Promise.reject(new Error('Google Maps API key is missing.'))
  }

  if (loadedApiKey && loadedApiKey !== apiKey) {
    googleMapsLoadPromise = null
    googleAuthErrorMessage = ''
  }

  if (window.google?.maps?.importLibrary && loadedApiKey === apiKey) {
    return Promise.resolve(window.google.maps)
  }

  if (googleMapsLoadPromise) {
    return googleMapsLoadPromise
  }

  loadedApiKey = apiKey
  googleAuthErrorMessage = ''

  window.gm_authFailure = () => {
    googleAuthErrorMessage =
      'Google Maps authentication failed. Verify VITE_GOOGLE_MAPS_API_KEY in .env, enabled APIs (Maps JavaScript API & Places API (New)), Billing, and HTTP referrer restrictions.'
  }

  googleMapsLoadPromise = new Promise((resolve, reject) => {
    const existing = document.querySelector('script[data-google-maps-loader="true"]')
    if (existing) {
      existing.addEventListener('load', () => resolve(window.google?.maps))
      existing.addEventListener('error', () => reject(new Error('Failed to load Google Maps script.')))
      return
    }

    const script = document.createElement('script')
    script.dataset.googleMapsLoader = 'true'
    script.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(apiKey)}&libraries=places&loading=async&v=weekly`
    script.async = true
    script.defer = true
    script.onload = () => {
      if (window.google?.maps) {
        resolve(window.google.maps)
      } else {
        googleMapsLoadPromise = null
        reject(new Error('Google Maps SDK failed to initialize.'))
      }
    }
    script.onerror = () => {
      googleMapsLoadPromise = null
      reject(new Error('Failed to load Google Maps JavaScript API.'))
    }
    document.head.appendChild(script)
  })

  return googleMapsLoadPromise
}

export async function createPlacesSessionToken() {
  const maps = await loadGoogleMaps()
  const placesLib = await maps.importLibrary('places')
  return new placesLib.AutocompleteSessionToken()
}

export async function fetchPlaceSuggestions(input, sessionToken = null) {
  const trimmed = String(input || '').trim()
  if (trimmed.length < 3) {
    return []
  }

  const cacheKey = trimmed.toLowerCase()
  if (suggestionCache.has(cacheKey)) {
    return suggestionCache.get(cacheKey)
  }

  if (googleAuthErrorMessage) {
    throw new Error(googleAuthErrorMessage)
  }

  const maps = await loadGoogleMaps()
  const placesLib = await maps.importLibrary('places')

  // Latest supported Google Places Autocomplete (New) API
  if (placesLib.AutocompleteSuggestion?.fetchAutocompleteSuggestions) {
    try {
      const request = {
        input: trimmed,
        ...(sessionToken ? { sessionToken } : {}),
      }
      const { suggestions } = await placesLib.AutocompleteSuggestion.fetchAutocompleteSuggestions(request)

      const mapped = (suggestions || [])
        .filter((item) => item.placePrediction)
        .map((item) => {
          const pred = item.placePrediction
          return {
            placeId: pred.placeId,
            mainText: pred.mainText?.text || pred.text?.text || '',
            secondaryText: pred.secondaryText?.text || '',
            fullText: pred.text?.text || pred.mainText?.text || '',
            prediction: pred,
            source: 'new',
          }
        })
      suggestionCache.set(cacheKey, mapped)
      return mapped
    } catch (err) {
      if (import.meta.env.DEV) {
        console.error('[Google Places Autocomplete (New) Error]', err)
      }
      const errText = extractErrorText(err).toLowerCase()
      const isNewApiDisabled =
        errText.includes('permission_denied') ||
        errText.includes('permission denied') ||
        errText.includes('access_denied') ||
        errText.includes('places api (new)') ||
        errText.includes('has not been used') ||
        errText.includes('not enabled') ||
        errText.includes('403')

      if (!isNewApiDisabled || !placesLib.AutocompleteService) {
        throw err
      }
    }
  }

  // Legacy Places AutocompleteService fallback if only legacy Places API is enabled on the key
  if (placesLib.AutocompleteService) {
    const service = new placesLib.AutocompleteService()
    return await new Promise((resolve, reject) => {
      service.getPlacePredictions(
        {
          input: trimmed,
          ...(sessionToken ? { sessionToken } : {}),
        },
        (predictions, status) => {
          const ok = placesLib.PlacesServiceStatus?.OK || 'OK'
          const zero = placesLib.PlacesServiceStatus?.ZERO_RESULTS || 'ZERO_RESULTS'
          if (status === zero) {
            resolve([])
            return
          }
          if (status !== ok || !predictions) {
            if (import.meta.env.DEV) {
              console.error('[Google Places Legacy Autocomplete Error]', status)
            }
            reject(new Error(`Google Places error: ${status}`))
            return
          }
          resolve(
            predictions.map((p) => ({
              placeId: p.place_id,
              mainText: p.structured_formatting?.main_text || p.description,
              secondaryText: p.structured_formatting?.secondary_text || '',
              fullText: p.description,
              source: 'legacy',
            }))
          )
        }
      )
    })
  }

  throw new Error('Google Places library is unavailable.')
}

export function extractCityFromPlace(addressComponents, fallbackName = '') {
  const components = addressComponents || []
  const getTypes = (c) => c.types || []
  const getText = (c) => c.longText || c.long_name || ''

  const locality = components.find(
    (c) =>
      getTypes(c).includes('locality') ||
      getTypes(c).includes('sublocality_level_1') ||
      getTypes(c).includes('administrative_area_level_3') ||
      getTypes(c).includes('administrative_area_level_2')
  )
  return getText(locality) || fallbackName
}

export async function fetchPlaceDetails(suggestion, sessionToken = null) {
  if (!suggestion) return null

  if (suggestion.placeId && placeDetailsCache.has(suggestion.placeId)) {
    return placeDetailsCache.get(suggestion.placeId)
  }

  const maps = await loadGoogleMaps()
  const placesLib = await maps.importLibrary('places')

  if (suggestion.source === 'new' && suggestion.prediction) {
    const place = suggestion.prediction.toPlace()
    await place.fetchFields({
      fields: ['id', 'displayName', 'formattedAddress', 'location', 'addressComponents'],
    })

    const lat = typeof place.location?.lat === 'function' ? place.location.lat() : (place.location?.lat ?? null)
    const lng = typeof place.location?.lng === 'function' ? place.location.lng() : (place.location?.lng ?? null)
    const name = place.displayName || suggestion.mainText || suggestion.fullText
    const formattedAddress = place.formattedAddress || suggestion.fullText || name
    const city = extractCityFromPlace(place.addressComponents, name)

    const result = {
      name,
      city: name || city,
      formattedAddress,
      placeId: place.id || suggestion.placeId,
      lat,
      lng,
    }
    if (result.placeId) {
      placeDetailsCache.set(result.placeId, result)
    }
    return result
  }

  if (placesLib.PlacesService) {
    const service = new placesLib.PlacesService(document.createElement('div'))
    return await new Promise((resolve, reject) => {
      service.getDetails(
        {
          placeId: suggestion.placeId,
          ...(sessionToken ? { sessionToken } : {}),
          fields: ['place_id', 'name', 'formatted_address', 'geometry', 'address_components'],
        },
        (place, status) => {
          const ok = placesLib.PlacesServiceStatus?.OK || 'OK'
          if (status !== ok || !place) {
            reject(new Error(`Unable to fetch place details (${status}).`))
            return
          }
          const lat = place.geometry?.location?.lat?.() ?? null
          const lng = place.geometry?.location?.lng?.() ?? null
          const name = place.name || suggestion.mainText || place.formatted_address
          const formattedAddress = place.formatted_address || suggestion.fullText || name
          const city = extractCityFromPlace(place.address_components, name)

          resolve({
            name,
            city: name || city,
            formattedAddress,
            placeId: place.place_id || suggestion.placeId,
            lat,
            lng,
          })
        }
      )
    })
  }

  throw new Error('Unable to load place details.')
}

const routeEstimateCache = new Map()

const AVERAGE_SPEED_KMH = {
  car: 55,
  bike: 45,
  bicycle: 45,
  minitruck: 40,
  bigtruck: 35,
}

export function formatDurationLabel(totalMinutes) {
  const mins = Math.max(1, Math.round(Number(totalMinutes) || 0))
  const hours = Math.floor(mins / 60)
  const rem = mins % 60
  if (hours > 0 && rem > 0) return `${hours}h ${rem}m`
  if (hours > 0) return `${hours}h`
  return `${rem}m`
}

export function calculateArrivalTime(departureTime, durationMinutes) {
  if (!departureTime || typeof departureTime !== 'string') {
    return { arrivalTime: '', dayOffset: 0 }
  }
  const match = departureTime.trim().match(/^(\d{1,2}):(\d{2})/)
  if (!match) {
    return { arrivalTime: '', dayOffset: 0 }
  }

  const depHours = Number(match[1])
  const depMins = Number(match[2])
  const duration = Math.max(1, Math.round(Number(durationMinutes) || 0))
  const totalMinutes = depHours * 60 + depMins + duration
  const dayOffset = Math.floor(totalMinutes / 1440)
  const wrapped = ((totalMinutes % 1440) + 1440) % 1440
  const arrHours = String(Math.floor(wrapped / 60)).padStart(2, '0')
  const arrMins = String(wrapped % 60).padStart(2, '0')

  return {
    arrivalTime: `${arrHours}:${arrMins}`,
    dayOffset,
  }
}

export function estimateFallbackRoute(originLat, originLng, destLat, destLng, vehicleType = 'car') {
  if (originLat == null || originLng == null || destLat == null || destLng == null) {
    return null
  }
  const toRad = (deg) => (deg * Math.PI) / 180
  const R = 6371
  const dLat = toRad(destLat - originLat)
  const dLng = toRad(destLng - originLng)
  const a =
    Math.sin(dLat / 2) ** 2 +
    Math.cos(toRad(originLat)) * Math.cos(toRad(destLat)) * Math.sin(dLng / 2) ** 2
  const straightKm = R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a))
  const roadKm = Math.max(1, Math.round(straightKm * 1.25 * 10) / 10)

  const speedKmh = AVERAGE_SPEED_KMH[vehicleType] || 50
  const durationMinutes = Math.max(15, Math.round((roadKm / speedKmh) * 60))

  return {
    distanceKm: roadKm,
    durationMinutes,
    durationLabel: formatDurationLabel(durationMinutes),
    source: 'estimated',
  }
}

export async function fetchRouteEstimate({
  originLat,
  originLng,
  destLat,
  destLng,
  originPlaceId = null,
  destPlaceId = null,
  vehicleType = 'car',
}) {
  if (originLat == null || originLng == null || destLat == null || destLng == null) {
    return null
  }

  const cacheKey = `${originLat},${originLng}|${destLat},${destLng}|${vehicleType}`
  if (routeEstimateCache.has(cacheKey)) {
    return routeEstimateCache.get(cacheKey)
  }

  try {
    const maps = await loadGoogleMaps()
    const routesLib = await maps.importLibrary('routes')
    const DirectionsService = routesLib?.DirectionsService || maps.DirectionsService

    if (DirectionsService) {
      const service = new DirectionsService()
      const origin = originPlaceId ? { placeId: originPlaceId } : { lat: originLat, lng: originLng }
      const destination = destPlaceId ? { placeId: destPlaceId } : { lat: destLat, lng: destLng }

      const result = await new Promise((resolve, reject) => {
        service.route(
          {
            origin,
            destination,
            travelMode: maps.TravelMode?.DRIVING || 'DRIVING',
          },
          (response, status) => {
            if (status === 'OK' && response?.routes?.[0]?.legs?.[0]) {
              resolve(response.routes[0].legs[0])
            } else {
              reject(new Error(`Directions status: ${status}`))
            }
          }
        )
      })

      const distanceMeters = Number(result.distance?.value || 0)
      const durationSeconds = Number(result.duration?.value || 0)

      if (distanceMeters > 0 && durationSeconds > 0) {
        const distanceKm = Math.round((distanceMeters / 1000) * 10) / 10
        let durationMinutes = Math.max(1, Math.round(durationSeconds / 60))

        // Adjust slightly for slower commercial trucks vs standard passenger cars
        if (vehicleType === 'minitruck') {
          durationMinutes = Math.round(durationMinutes * 1.15)
        } else if (vehicleType === 'bigtruck') {
          durationMinutes = Math.round(durationMinutes * 1.3)
        }

        const estimate = {
          distanceKm,
          durationMinutes,
          durationLabel: formatDurationLabel(durationMinutes),
          source: 'google',
        }
        routeEstimateCache.set(cacheKey, estimate)
        return estimate
      }
    }
  } catch {
    // Fall back to road-adjusted Haversine estimate when Directions API is unavailable
  }

  const fallback = estimateFallbackRoute(originLat, originLng, destLat, destLng, vehicleType)
  if (fallback) {
    routeEstimateCache.set(cacheKey, fallback)
  }
  return fallback
}
