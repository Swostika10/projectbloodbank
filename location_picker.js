document.addEventListener('DOMContentLoaded', function () {
    if (typeof L === 'undefined') {
        return;
    }

    var defaultCenter = [27.7172, 85.3240];

    document.querySelectorAll('[data-location-picker]').forEach(function (picker) {
        var addressInputId = picker.getAttribute('data-address-input-id');
        var addressInput = addressInputId ? document.getElementById(addressInputId) : null;
        var mapElement = picker.querySelector('[data-location-map]');
        var latitudeInput = picker.querySelector('[data-location-latitude]');
        var longitudeInput = picker.querySelector('[data-location-longitude]');
        var statusElement = picker.querySelector('[data-location-status]');
        var coordsElement = picker.querySelector('[data-location-coords]');
        var searchButton = picker.querySelector('[data-location-search]');
        var currentLocationButton = picker.querySelector('[data-location-current]');
        var lookupUrl = picker.getAttribute('data-lookup-url') || '';
        var isReadOnly = picker.getAttribute('data-location-readonly') === 'true';
        var initialLatitude = parseFloat(latitudeInput.value);
        var initialLongitude = parseFloat(longitudeInput.value);
        var hasInitialCoordinates = !Number.isNaN(initialLatitude) && !Number.isNaN(initialLongitude);
        var marker = null;

        var map = L.map(mapElement).setView(
            hasInitialCoordinates ? [initialLatitude, initialLongitude] : defaultCenter,
            hasInitialCoordinates ? 15 : 12
        );

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(map);

        function setStatus(message, isError) {
            if (!statusElement) {
                return;
            }

            statusElement.textContent = message;
            statusElement.classList.toggle('is-error', Boolean(isError));
        }

        function updateCoordinateLabel(latitude, longitude) {
            if (!coordsElement) {
                return;
            }

            coordsElement.textContent = 'Latitude: ' + latitude.toFixed(6) + ' | Longitude: ' + longitude.toFixed(6);
        }

        function placeMarker(latitude, longitude, zoomLevel, message) {
            if (!marker) {
                marker = L.marker([latitude, longitude], { draggable: !isReadOnly }).addTo(map);

                if (!isReadOnly) {
                    marker.on('dragend', function () {
                        var point = marker.getLatLng();
                        placeMarker(point.lat, point.lng, map.getZoom(), 'Pin moved. Exact location updated.');
                    });
                }
            } else {
                marker.setLatLng([latitude, longitude]);
            }

            latitudeInput.value = latitude.toFixed(6);
            longitudeInput.value = longitude.toFixed(6);
            updateCoordinateLabel(latitude, longitude);
            map.setView([latitude, longitude], zoomLevel || 15);
            setStatus(message || 'Exact location selected on the map.', false);
        }

        if (!isReadOnly) {
            map.on('click', function (event) {
                placeMarker(event.latlng.lat, event.latlng.lng, map.getZoom(), 'Pin placed from the map. Exact location updated.');
            });
        }

        if (hasInitialCoordinates) {
            placeMarker(
                initialLatitude,
                initialLongitude,
                15,
                isReadOnly ? 'Saved exact location loaded in preview mode.' : 'Saved exact location loaded.'
            );
        } else {
            setStatus(
                isReadOnly
                    ? 'This map is view-only. No editable request coordinates were saved yet.'
                    : 'Search the address, click the map, or use your current location to place the pin.',
                false
            );
        }

        if (searchButton && !isReadOnly) {
            searchButton.addEventListener('click', function () {
                var address = addressInput ? addressInput.value.trim() : '';
                if (address === '') {
                    setStatus('Enter the address first, then click "Find on map".', true);
                    return;
                }

                searchButton.disabled = true;
                setStatus('Finding the address on the map...', false);

                fetch(lookupUrl + '?address=' + encodeURIComponent(address), {
                    headers: {
                        'Accept': 'application/json'
                    }
                })
                    .then(function (response) {
                        return response.json().then(function (payload) {
                            if (!response.ok || !payload.success) {
                                throw new Error(payload.error || 'Unable to find that address on the map.');
                            }

                            return payload;
                        });
                    })
                    .then(function (payload) {
                        placeMarker(parseFloat(payload.latitude), parseFloat(payload.longitude), 16, 'Address found. Drag the pin if you need to adjust the exact spot.');
                    })
                    .catch(function (error) {
                        setStatus(error.message, true);
                    })
                    .finally(function () {
                        searchButton.disabled = false;
                    });
            });
        }

        if (currentLocationButton && !isReadOnly) {
            currentLocationButton.addEventListener('click', function () {
                if (!navigator.geolocation) {
                    setStatus('Your browser does not support current-location lookup.', true);
                    return;
                }

                currentLocationButton.disabled = true;
                setStatus('Fetching your current location...', false);

                navigator.geolocation.getCurrentPosition(
                    function (position) {
                        placeMarker(position.coords.latitude, position.coords.longitude, 16, 'Current location loaded. Drag the pin if you want to fine-tune it.');
                        currentLocationButton.disabled = false;
                    },
                    function (error) {
                        var message = 'Unable to fetch your current location.';

                        if (error && error.code === error.PERMISSION_DENIED) {
                            message = 'Location permission was denied by the browser.';
                        }

                        setStatus(message, true);
                        currentLocationButton.disabled = false;
                    },
                    {
                        enableHighAccuracy: true,
                        timeout: 10000,
                        maximumAge: 0
                    }
                );
            });
        }
    });
});
