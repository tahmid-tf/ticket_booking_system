import 'leaflet/dist/leaflet.css';
import { useEffect } from 'react';
import { CircleMarker, MapContainer, TileLayer, useMap, useMapEvents } from 'react-leaflet';

export interface LatLng {
    lat: number;
    lng: number;
}

interface VenueMapProps {
    center: LatLng;
    pin: LatLng | null;
    onPick?: (position: LatLng) => void;
    className?: string;
}

function PickHandler({ onPick }: { onPick: (position: LatLng) => void }) {
    useMapEvents({ click: (event) => onPick({ lat: Number(event.latlng.lat.toFixed(6)), lng: Number(event.latlng.lng.toFixed(6)) }) });

    return null;
}

function Recenter({ center }: { center: LatLng }) {
    const map = useMap();

    useEffect(() => {
        map.setView(center, map.getZoom() < 13 ? 13 : map.getZoom());
    }, [map, center.lat, center.lng]); // eslint-disable-line react-hooks/exhaustive-deps

    return null;
}

/**
 * OpenStreetMap with a single pin. Click the map to move the pin when onPick is given.
 * Loaded lazily in the browser only (Leaflet needs `window`).
 */
export default function VenueMap({ center, pin, onPick, className }: VenueMapProps) {
    return (
        <MapContainer center={center} zoom={13} scrollWheelZoom={false} className={className} style={{ minHeight: 240 }}>
            <TileLayer attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors' url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png" />
            {pin && <CircleMarker center={pin} radius={10} pathOptions={{ color: '#fff', weight: 3, fillColor: '#e11d48', fillOpacity: 1 }} />}
            {onPick && <PickHandler onPick={onPick} />}
            <Recenter center={pin ?? center} />
        </MapContainer>
    );
}
