import 'leaflet/dist/leaflet.css';
import L from 'leaflet';
import { useEffect, useRef } from 'react';
import { cx } from '../cx';

export interface MapPin {
  id: number;
  lat: number;
  lng: number;
  /** Shown on hover and read by screen readers. */
  label: string;
  /** Short text inside the pin, for example the value. */
  short?: string;
  /** Drawn muted (Discover's All tab: invitations the member is not eligible for). */
  muted?: boolean;
}

export interface MapViewProps {
  pins: readonly MapPin[];
  /** The viewer's position (a pulsing dot). */
  me?: { lat: number; lng: number } | null;
  /** Asked for by the member (Use my location): the map goes there each time this is a new object, and stays there. */
  focus?: { lat: number; lng: number } | null;
  activeId?: number | null;
  onSelect?: (id: number) => void;
  /** Accessible name for the map region. */
  label: string;
  /** On phones the map starts at the very top of the screen: its buttons keep clear of the clock. */
  bleeds?: boolean;
  className?: string;
}

/** The Discover map: OpenStreetMap tiles, one pin per brand location. */
export function MapView({ pins, me, focus, activeId, onSelect, label, bleeds, className }: MapViewProps) {
  const host = useRef<HTMLDivElement>(null);
  const map = useRef<L.Map | null>(null);
  const layer = useRef<L.LayerGroup | null>(null);
  const self = useRef<L.Marker | null>(null);
  const here = useRef(me);
  here.current = me;
  const select = useRef(onSelect);
  select.current = onSelect;
  // The same places in another order are the same map.
  const known = !!me;
  const places = JSON.stringify([...pins].sort((a, b) => a.id - b.id || a.lat - b.lat || a.lng - b.lng));

  useEffect(() => {
    if (!host.current || map.current) return;
    const m = L.map(host.current, { zoomControl: true, attributionControl: true, scrollWheelZoom: false }).setView([38.72, -9.14], 12);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
    }).addTo(m);
    layer.current = L.layerGroup().addTo(m);
    map.current = m;
    const ro = new ResizeObserver(() => m.invalidateSize());
    ro.observe(host.current);
    return () => {
      ro.disconnect();
      // Stop any running pan/zoom first: removing a map mid-animation makes
      // Leaflet's pending transition read the removed pane (_leaflet_pos).
      m.stop();
      m.off();
      m.remove();
      map.current = null;
    };
  }, []);

  useEffect(() => {
    const m = map.current;
    const g = layer.current;
    if (!m || !g) return;
    g.clearLayers();
    const points: L.LatLngExpression[] = [];
    for (const p of JSON.parse(places) as MapPin[]) {
      const icon = L.divIcon({ className: '', html: `<div class="ch-pin${p.id === activeId ? ' is-active' : ''}${p.muted ? ' is-muted' : ''}">${p.short ?? ''}</div>`, iconSize: [28, 28], iconAnchor: [14, 14] });
      L.marker([p.lat, p.lng], { icon, title: p.label, keyboard: true }).on('click', () => select.current?.(p.id)).addTo(g);
      points.push([p.lat, p.lng]);
    }
    if (here.current) points.push([here.current.lat, here.current.lng]);
    if (points.length === 1) m.setView(points[0]!, 14, { animate: false });
    else if (points.length > 1) m.fitBounds(L.latLngBounds(points), { padding: [40, 40], maxZoom: 15, animate: false });
    // Only when there is something else to show, or the first time the member's place is known.
  }, [places, known, activeId]);

  useEffect(() => {
    self.current?.remove();
    self.current = me && map.current ? L.marker([me.lat, me.lng], { icon: L.divIcon({ className: '', html: '<div class="ch-me"></div>', iconSize: [16, 16], iconAnchor: [8, 8] }), interactive: false }).addTo(map.current) : null;
  }, [me]);

  useEffect(() => {
    if (focus) map.current?.setView([focus.lat, focus.lng], 13);
  }, [focus]);

  return <div ref={host} role="region" aria-label={label} className={cx('ch-map overflow-hidden', bleeds && 'ch-map-bleed', className)} />;
}
