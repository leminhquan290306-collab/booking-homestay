document.addEventListener('DOMContentLoaded', function () {
    const minPrice = document.getElementById('minPrice');
    const maxPrice = document.getElementById('maxPrice');

    if (!minPrice || !maxPrice) return;

    const minText = document.getElementById('minPriceText');
    const maxText = document.getElementById('maxPriceText');
    const fill = document.getElementById('priceRangeFill');
    const summary = document.getElementById('priceSummary');
    const reset = document.getElementById('resetPriceRange');

    const MIN = 100000;
    const MAX = 100000000;
    const STEP = 100000;

    function formatPrice(value) {
        return Number(value).toLocaleString('vi-VN') + 'đ';
    }

    function updateRange(changed) {
        let min = Number(minPrice.value);
        let max = Number(maxPrice.value);

        if (min >= max) {
            if (changed === minPrice) {
                min = max - STEP;
                minPrice.value = min;
            } else {
                max = min + STEP;
                maxPrice.value = max;
            }
        }

        minText.textContent = formatPrice(min);
        maxText.textContent = formatPrice(max);

        const minPercent = ((min - MIN) / (MAX - MIN)) * 100;
        const maxPercent = ((max - MIN) / (MAX - MIN)) * 100;

        fill.style.left = minPercent + '%';
        fill.style.width = (maxPercent - minPercent) + '%';

        summary.textContent =
            formatPrice(min) + ' - ' + formatPrice(max);
    }

    minPrice.addEventListener('input', function () {
        updateRange(minPrice);
    });

    maxPrice.addEventListener('input', function () {
        updateRange(maxPrice);
    });

    if (reset) {
        reset.addEventListener('click', function () {
            minPrice.value = MIN;
            maxPrice.value = MAX;
            updateRange();
        });
    }

    updateRange();
});


function initHomestayLocationMap() {
    const mapElement = document.getElementById('homestay-location-map');

    if (!mapElement || typeof L === 'undefined') return;

    // Không khởi tạo bản đồ hai lần
    if (mapElement._leaflet_id) return;

    const latitudeInput = document.getElementById('latitude');
    const longitudeInput = document.getElementById('longitude');

    if (!latitudeInput || !longitudeInput) return;

    const defaultLat = 16.0471;
    const defaultLng = 108.2068;

    const savedLat = parseFloat(latitudeInput.value);
    const savedLng = parseFloat(longitudeInput.value);

    const hasLocation =
        latitudeInput.value.trim() !== '' &&
        longitudeInput.value.trim() !== '' &&
        Number.isFinite(savedLat) &&
        Number.isFinite(savedLng) &&
        savedLat >= -90 && savedLat <= 90 &&
        savedLng >= -180 && savedLng <= 180;

    const initialLat = hasLocation ? savedLat : defaultLat;
    const initialLng = hasLocation ? savedLng : defaultLng;

    const map = L.map(mapElement).setView(
        [initialLat, initialLng],
        hasLocation ? 16 : 12
    );

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors',
        maxZoom: 19
    }).addTo(map);

    let marker = null;

    function updateLocation(lat, lng) {
        latitudeInput.value = lat.toFixed(7);
        longitudeInput.value = lng.toFixed(7);
    }

    function placeMarker(lat, lng) {
        if (!marker) {
            marker = L.marker([lat, lng], {
                draggable: true
            }).addTo(map);

            marker.on('dragend', function (event) {
                const position = event.target.getLatLng();
                updateLocation(position.lat, position.lng);
            });
        } else {
            marker.setLatLng([lat, lng]);
        }

        updateLocation(lat, lng);
    }

    if (hasLocation) {
        placeMarker(initialLat, initialLng);
    }

    map.on('click', function (event) {
        placeMarker(event.latlng.lat, event.latlng.lng);
    });

    function updateFromInputs() {
        const lat = parseFloat(latitudeInput.value);
        const lng = parseFloat(longitudeInput.value);

        if (
            latitudeInput.value.trim() === '' ||
            longitudeInput.value.trim() === '' ||
            !Number.isFinite(lat) ||
            !Number.isFinite(lng) ||
            lat < -90 || lat > 90 ||
            lng < -180 || lng > 180
        ) return;

        placeMarker(lat, lng);
        map.setView([lat, lng], 16);
    }

    latitudeInput.addEventListener('change', updateFromInputs);
    longitudeInput.addEventListener('change', updateFromInputs);

    setTimeout(function () {
        map.invalidateSize();
    }, 300);

    console.log('Homestay map initialized successfully');
}

// Khởi tạo đúng theo trạng thái tải trang
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initHomestayLocationMap);
} else {
    initHomestayLocationMap();
}
