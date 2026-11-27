"use client";

import Link from "next/link";
import { FormEvent, useCallback, useEffect, useMemo, useState } from "react";
import { apiRequest, errorText, formatHarare, harareInputToIso } from "@/lib/api-client";

type Terminal = { id: number; name: string; city: string };
type Route = { id: number; name: string; origin_terminal_id: number; destination_terminal_id: number; duration_minutes: number; distance_km: number | null; active: boolean };
type BusDocument = { document_type: string; status: string; expires_on: string | null };
type Bus = { id: number; registration_number: string; model: string; seat_capacity: number; seats_count: number; status: string; documents: BusDocument[] };
type Schedule = { id: number; name: string; status: string; amount: string; currency: string; starts_at: string; ends_at: string | null; data: { route_id: number; bus_id: number; days_of_week: number[]; departure_time: string } };
type Trip = { id: number; departs_at: string; base_fare: string; currency: string; status: string; confirmed_passengers: number; route: { name: string } | null; bus: { registration_number: string } | null };
type Page<T> = { data: T[] };

const days = [[1, "Mon"], [2, "Tue"], [3, "Wed"], [4, "Thu"], [5, "Fri"], [6, "Sat"], [7, "Sun"]] as const;
const currencies = ["USD", "ZWG", "ZAR"];
const sellableStatuses = new Set(["published", "available", "almost_full"]);
const card = "mt-8 rounded-3xl bg-white p-6 shadow-sm lg:p-7";
const primaryButton = "rounded-xl bg-[#ef5b35] px-5 py-3 text-sm font-bold text-white disabled:opacity-50";
const quietButton = "rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-bold hover:bg-slate-50";

/** Ready to sell only with approved, unexpired insurance and permit — the backend enforces the same rule. */
function busIsReady(bus: Bus): boolean {
  return ["insurance", "permit"].every((type) => bus.documents.some((document) => document.document_type === type && document.status === "approved" && (!document.expires_on || new Date(document.expires_on) > new Date())));
}

export default function OperatorRoutesPage() {
  const [terminals, setTerminals] = useState<Terminal[]>([]);
  const [routes, setRoutes] = useState<Route[]>([]);
  const [buses, setBuses] = useState<Bus[]>([]);
  const [schedules, setSchedules] = useState<Schedule[]>([]);
  const [trips, setTrips] = useState<Trip[]>([]);
  const [message, setMessage] = useState<{ text: string; error?: boolean } | null>(null);

  const load = useCallback(async () => {
    try {
      const [terminalPage, routePage, busPage, schedulePage, tripPage] = await Promise.all([
        apiRequest<Page<Terminal>>("/terminals"),
        apiRequest<Page<Route>>("/management/routes/records?per_page=100"),
        apiRequest<Page<Bus>>("/fleet/buses"),
        apiRequest<Page<Schedule>>("/schedules"),
        apiRequest<Page<Trip>>("/trip-management?upcoming=1"),
      ]);
      setTerminals(terminalPage.data); setRoutes(routePage.data); setBuses(busPage.data); setSchedules(schedulePage.data); setTrips(tripPage.data);
    } catch (error) { setMessage({ text: errorText(error), error: true }); }
  }, []);
  useEffect(() => { queueMicrotask(load); }, [load]);

  const notify = useCallback((text: string, error = false) => setMessage({ text, error }), []);
  const run = useCallback(async (action: () => Promise<string>) => {
    try { notify(await action()); await load(); } catch (error) { notify(errorText(error), true); }
  }, [load, notify]);

  const terminalName = useCallback((id: number) => { const terminal = terminals.find((item) => item.id === id); return terminal ? `${terminal.name}, ${terminal.city}` : `Station #${id}`; }, [terminals]);
  const readyBuses = buses.filter(busIsReady);
  const activeRoutes = routes.filter((route) => route.active);

  return <main className="min-h-screen bg-[#eef2f1] text-slate-950">
    <header className="bg-[#0c312d] px-5 py-8 text-white lg:px-8"><div className="mx-auto max-w-7xl"><p className="text-xs font-black uppercase tracking-[.2em] text-emerald-300">Operator</p><h1 className="mt-2 text-3xl font-black">Routes, timetables & prices</h1><p className="mt-2 max-w-3xl text-sm text-emerald-50/75">Add the routes you run, publish a timetable with its fare, and adjust prices. Passengers only see trips you publish here.</p></div></header>
    <div className="mx-auto max-w-7xl px-5 pb-16 lg:px-8">
      {message && <p role="status" className={`mt-6 rounded-2xl p-4 text-sm ${message.error ? "bg-red-50 text-red-900" : "bg-emerald-50 text-emerald-900"}`}>{message.text}</p>}
      <SetupChecklist routes={routes.length} buses={buses.length} readyBuses={readyBuses.length} schedules={schedules.filter((schedule) => schedule.status === "active").length} />
      <RoutesSection routes={routes} terminals={terminals} terminalName={terminalName} run={run} />
      <TimetablesSection schedules={schedules} routes={activeRoutes} allRoutes={routes} buses={buses} readyBuses={readyBuses} run={run} />
      <TripsSection trips={trips} routes={activeRoutes} readyBuses={readyBuses} run={run} />
    </div>
  </main>;
}

function SetupChecklist({ routes, buses, readyBuses, schedules }: { routes: number; buses: number; readyBuses: number; schedules: number }) {
  const steps = [
    { done: buses > 0, label: "Add your buses", detail: "Registration, model and seats", href: "/operator/fleet" },
    { done: readyBuses > 0, label: "Get insurance & permit approved", detail: "Upload them on the fleet page; the platform reviews them", href: "/operator/fleet" },
    { done: routes > 0, label: "Add a route", detail: "From one station to another" },
    { done: schedules > 0, label: "Publish a timetable", detail: "Days, departure time and fare" },
  ];
  if (steps.every((step) => step.done)) return null;
  return <section className={card}><h2 className="text-xl font-black">Getting ready to sell tickets</h2><ol className="mt-4 grid gap-3 md:grid-cols-4">{steps.map((step, index) => <li key={step.label} className={`rounded-2xl border p-4 ${step.done ? "border-emerald-200 bg-emerald-50" : "border-slate-200"}`}><p className="text-xs font-bold uppercase text-slate-500">Step {index + 1}{step.done ? " · done" : ""}</p><p className="mt-1 font-black">{step.label}</p><p className="mt-1 text-sm text-slate-500">{step.detail}</p>{step.href && !step.done && <Link href={step.href} className="mt-2 inline-block text-sm font-bold text-emerald-800">Open fleet →</Link>}</li>)}</ol></section>;
}

function RoutesSection({ routes, terminals, terminalName, run }: { routes: Route[]; terminals: Terminal[]; terminalName: (id: number) => string; run: (action: () => Promise<string>) => Promise<void> }) {
  const [adding, setAdding] = useState(false);

  async function addRoute(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const origin = Number(form.get("origin")); const destination = Number(form.get("destination"));
    const originTerminal = terminals.find((terminal) => terminal.id === origin); const destinationTerminal = terminals.find((terminal) => terminal.id === destination);
    const distance = String(form.get("distance") ?? "").trim();
    const name = String(form.get("name") ?? "").trim() || `${originTerminal?.city} to ${destinationTerminal?.city}`;
    await run(async () => {
      await apiRequest("/management/routes/records", { body: { origin_terminal_id: origin, destination_terminal_id: destination, name, duration_minutes: Number(form.get("hours")) * 60 + Number(form.get("minutes")), distance_km: distance ? Number(distance) : null, active: true, status: "active" } });
      setAdding(false);
      return `Route “${name}” added.`;
    });
  }

  return <section className={card}>
    <div className="flex flex-wrap items-center justify-between gap-4"><div><h2 className="text-xl font-black">Routes</h2><p className="text-sm text-slate-500">Station to station. Add the return journey as its own route.</p></div><button onClick={() => setAdding(!adding)} className={primaryButton}>{adding ? "Close" : "Add route"}</button></div>
    {adding && <form onSubmit={addRoute} className="mt-6 grid gap-4 rounded-2xl bg-slate-50 p-5 md:grid-cols-3">
      <label className="text-sm font-bold">From<select required name="origin" className="input mt-2" defaultValue=""><option value="" disabled>Choose station</option>{terminals.map((terminal) => <option key={terminal.id} value={terminal.id}>{terminal.city} — {terminal.name}</option>)}</select></label>
      <label className="text-sm font-bold">To<select required name="destination" className="input mt-2" defaultValue=""><option value="" disabled>Choose station</option>{terminals.map((terminal) => <option key={terminal.id} value={terminal.id}>{terminal.city} — {terminal.name}</option>)}</select></label>
      <label className="text-sm font-bold">Route name (optional)<input name="name" placeholder="e.g. Harare to Bulawayo" className="input mt-2" /></label>
      <div className="grid grid-cols-2 gap-3"><label className="text-sm font-bold">Journey hours<input required name="hours" type="number" min={0} max={48} defaultValue={0} className="input mt-2" /></label><label className="text-sm font-bold">Minutes<input required name="minutes" type="number" min={0} max={59} step={5} defaultValue={0} className="input mt-2" /></label></div>
      <label className="text-sm font-bold">Distance in km (optional)<input name="distance" type="number" min={1} className="input mt-2" /></label>
      <div className="flex items-end"><button className={primaryButton}>Save route</button></div>
      <p className="text-xs text-slate-500 md:col-span-3">Station missing? Ask the platform administrator to add it — stations are shared by all operators.</p>
    </form>}
    <div className="mt-6 overflow-x-auto"><table className="w-full text-left text-sm"><thead className="bg-slate-50 text-xs uppercase text-slate-500"><tr><th className="p-3">Route</th><th className="p-3">Stations</th><th className="p-3">Journey</th><th className="p-3">Status</th><th className="p-3"></th></tr></thead><tbody>
      {routes.map((route) => <tr key={route.id} className="border-t border-slate-100">
        <td className="p-3 font-bold">{route.name}</td>
        <td className="p-3 text-slate-600">{terminalName(route.origin_terminal_id)} → {terminalName(route.destination_terminal_id)}</td>
        <td className="p-3">{Math.floor(route.duration_minutes / 60)}h {route.duration_minutes % 60}m{route.distance_km ? ` · ${route.distance_km} km` : ""}</td>
        <td className="p-3"><span className={`rounded-full px-3 py-1 text-xs font-bold ${route.active ? "bg-emerald-50 text-emerald-800" : "bg-slate-100 text-slate-600"}`}>{route.active ? "Active" : "Inactive"}</span></td>
        <td className="p-3 text-right"><button className={quietButton} onClick={() => run(async () => { await apiRequest(`/management/routes/records/${route.id}`, { method: "PUT", body: { active: !route.active, status: route.active ? "suspended" : "active" } }); return `${route.name} ${route.active ? "deactivated" : "activated"}.`; })}>{route.active ? "Deactivate" : "Activate"}</button></td>
      </tr>)}
    </tbody></table>{!routes.length && <p className="p-8 text-center text-sm text-slate-500">No routes yet. Add the first route you run.</p>}</div>
  </section>;
}

function TimetablesSection({ schedules, routes, allRoutes, buses, readyBuses, run }: { schedules: Schedule[]; routes: Route[]; allRoutes: Route[]; buses: Bus[]; readyBuses: Bus[]; run: (action: () => Promise<string>) => Promise<void> }) {
  const [adding, setAdding] = useState(false);
  const [repricing, setRepricing] = useState<Schedule | null>(null);
  const today = useMemo(() => new Date().toISOString().slice(0, 10), []);

  async function addSchedule(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const chosenDays = form.getAll("days").map(Number);
    const route = routes.find((item) => item.id === Number(form.get("route")));
    const departureTime = String(form.get("departure_time"));
    await run(async () => {
      if (!chosenDays.length) throw new Error("Choose at least one day of the week.");
      const result = await apiRequest<{ trips_created: number }>("/schedules", { body: { name: `${route?.name ?? "Service"} ${departureTime}`, route_id: route?.id, bus_id: Number(form.get("bus")), days_of_week: chosenDays, departure_time: departureTime, timezone: "Africa/Harare", starts_on: form.get("starts_on"), ends_on: form.get("ends_on") || null, fare: Number(form.get("fare")), currency: form.get("currency"), generate_days: 60 } });
      setAdding(false);
      return `Timetable published: ${result.trips_created} departures are now on sale for the next 60 days. New dates are added automatically.`;
    });
  }

  async function reprice(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!repricing) return;
    const fare = Number(new FormData(event.currentTarget).get("fare"));
    await run(async () => {
      const result = await apiRequest<{ trips_repriced: number }>(`/schedules/${repricing.id}`, { method: "PUT", body: { fare } });
      setRepricing(null);
      return `New fare ${repricing.currency} ${fare.toFixed(2)} applied to ${result.trips_repriced} upcoming departures. Tickets already sold keep their price.`;
    });
  }

  const routeName = (id: number) => allRoutes.find((route) => route.id === id)?.name ?? `Route #${id}`;
  const busName = (id: number) => buses.find((bus) => bus.id === id)?.registration_number ?? `Bus #${id}`;

  return <section className={card}>
    <div className="flex flex-wrap items-center justify-between gap-4"><div><h2 className="text-xl font-black">Timetables & fares</h2><p className="text-sm text-slate-500">Regular departures. Trips are created automatically for the days you choose.</p></div><button onClick={() => setAdding(!adding)} disabled={!routes.length} className={primaryButton}>{adding ? "Close" : "Add timetable"}</button></div>
    {adding && <form onSubmit={addSchedule} className="mt-6 grid gap-4 rounded-2xl bg-slate-50 p-5 md:grid-cols-3">
      <label className="text-sm font-bold">Route<select required name="route" className="input mt-2" defaultValue=""><option value="" disabled>Choose route</option>{routes.map((route) => <option key={route.id} value={route.id}>{route.name}</option>)}</select></label>
      <label className="text-sm font-bold">Bus<select required name="bus" className="input mt-2" defaultValue=""><option value="" disabled>{readyBuses.length ? "Choose bus" : "No bus with approved documents yet"}</option>{readyBuses.map((bus) => <option key={bus.id} value={bus.id}>{bus.registration_number} · {bus.seats_count || bus.seat_capacity} seats</option>)}</select></label>
      <label className="text-sm font-bold">Departure time (Harare)<input required name="departure_time" type="time" className="input mt-2" /></label>
      <fieldset className="md:col-span-3"><legend className="text-sm font-bold">Runs on</legend><div className="mt-2 flex flex-wrap gap-2">{days.map(([value, label]) => <label key={value} className="flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm"><input type="checkbox" name="days" value={value} defaultChecked />{label}</label>)}</div></fieldset>
      <div className="grid grid-cols-[1fr_auto] gap-3"><label className="text-sm font-bold">Fare per seat<input required name="fare" type="number" min={0} step="0.01" className="input mt-2" /></label><label className="text-sm font-bold">Currency<select name="currency" className="input mt-2">{currencies.map((currency) => <option key={currency}>{currency}</option>)}</select></label></div>
      <label className="text-sm font-bold">First day<input required name="starts_on" type="date" min={today} defaultValue={today} className="input mt-2" /></label>
      <label className="text-sm font-bold">Last day (optional)<input name="ends_on" type="date" min={today} className="input mt-2" /></label>
      <div className="md:col-span-3"><button disabled={!readyBuses.length} className={primaryButton}>Publish timetable</button></div>
    </form>}
    <div className="mt-6 overflow-x-auto"><table className="w-full text-left text-sm"><thead className="bg-slate-50 text-xs uppercase text-slate-500"><tr><th className="p-3">Route</th><th className="p-3">Departs</th><th className="p-3">Days</th><th className="p-3">Bus</th><th className="p-3">Fare</th><th className="p-3">Status</th><th className="p-3"></th></tr></thead><tbody>
      {schedules.map((schedule) => <tr key={schedule.id} className="border-t border-slate-100">
        <td className="p-3 font-bold">{routeName(schedule.data.route_id)}</td>
        <td className="p-3">{schedule.data.departure_time}</td>
        <td className="p-3 text-slate-600">{schedule.data.days_of_week.length === 7 ? "Daily" : days.filter(([value]) => schedule.data.days_of_week.includes(value)).map(([, label]) => label).join(", ")}</td>
        <td className="p-3">{busName(schedule.data.bus_id)}</td>
        <td className="p-3 font-bold">{schedule.currency} {Number(schedule.amount).toFixed(2)}</td>
        <td className="p-3 capitalize">{schedule.status}{schedule.ends_at ? <span className="block text-xs text-slate-500">until {schedule.ends_at.slice(0, 10)}</span> : null}</td>
        <td className="p-3"><div className="flex justify-end gap-2">
          {schedule.status !== "cancelled" && <button className={quietButton} onClick={() => setRepricing(schedule)}>Change fare</button>}
          {schedule.status === "active" && <button className={quietButton} onClick={() => run(async () => { await apiRequest(`/schedules/${schedule.id}`, { method: "PUT", body: { status: "paused" } }); return "Timetable paused. Trips already created stay on sale; cancel them individually if needed."; })}>Pause</button>}
          {schedule.status === "paused" && <button className={quietButton} onClick={() => run(async () => { await apiRequest(`/schedules/${schedule.id}`, { method: "PUT", body: { status: "active" } }); return "Timetable resumed. New dates are added overnight."; })}>Resume</button>}
        </div></td>
      </tr>)}
    </tbody></table>{!schedules.length && <p className="p-8 text-center text-sm text-slate-500">No timetables yet.</p>}</div>
    {repricing && <div className="fixed inset-0 z-20 grid place-items-center bg-slate-950/60 p-5"><form onSubmit={reprice} className="w-full max-w-md rounded-3xl bg-white p-7"><h2 className="text-2xl font-black">Change fare</h2><p className="mt-2 text-sm text-slate-500">{routeName(repricing.data.route_id)} at {repricing.data.departure_time}. Applies to all upcoming departures of this timetable; tickets already sold keep their price.</p><label className="mt-5 block text-sm font-bold">New fare ({repricing.currency})<input required autoFocus name="fare" type="number" min={0} step="0.01" defaultValue={Number(repricing.amount).toFixed(2)} className="input mt-2" /></label><div className="mt-6 flex justify-end gap-3"><button type="button" onClick={() => setRepricing(null)} className="rounded-xl border border-slate-200 px-5 py-3 font-bold">Cancel</button><button className={primaryButton}>Save fare</button></div></form></div>}
  </section>;
}

function TripsSection({ trips, routes, readyBuses, run }: { trips: Trip[]; routes: Route[]; readyBuses: Bus[]; run: (action: () => Promise<string>) => Promise<void> }) {
  const [adding, setAdding] = useState(false);
  const [editing, setEditing] = useState<{ trip: Trip; mode: "price" | "cancel" } | null>(null);

  async function addTrip(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const route = routes.find((item) => item.id === Number(form.get("route")));
    if (!route) return;
    const departsAt = new Date(harareInputToIso(String(form.get("departs_at"))));
    await run(async () => {
      const created = await apiRequest<{ data: { id: number } }>("/management/trips/records", { body: { route_id: route.id, bus_id: Number(form.get("bus")), departs_at: departsAt.toISOString(), arrives_at: new Date(departsAt.getTime() + route.duration_minutes * 60_000).toISOString(), base_fare: Number(form.get("fare")), currency: form.get("currency"), status: "draft" } });
      await apiRequest(`/trips/${created.data.id}/publication`, { method: "POST" });
      setAdding(false);
      return "Extra trip published and on sale.";
    });
  }

  async function saveEdit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!editing) return;
    const form = new FormData(event.currentTarget);
    await run(async () => {
      if (editing.mode === "price") {
        await apiRequest(`/management/trips/records/${editing.trip.id}`, { method: "PUT", body: { base_fare: Number(form.get("fare")) } });
      } else {
        await apiRequest(`/trips/${editing.trip.id}/cancellation`, { body: { reason: form.get("reason") } });
      }
      setEditing(null);
      return editing.mode === "price" ? "Trip price updated. Tickets already sold keep their price." : "Trip cancelled. Booked passengers are notified.";
    });
  }

  return <section className={card}>
    <div className="flex flex-wrap items-center justify-between gap-4"><div><h2 className="text-xl font-black">Upcoming trips</h2><p className="text-sm text-slate-500">Change the price of a single departure, add an extra trip, or cancel one.</p></div><button onClick={() => setAdding(!adding)} disabled={!routes.length} className={primaryButton}>{adding ? "Close" : "Add extra trip"}</button></div>
    {adding && <form onSubmit={addTrip} className="mt-6 grid gap-4 rounded-2xl bg-slate-50 p-5 md:grid-cols-3">
      <label className="text-sm font-bold">Route<select required name="route" className="input mt-2" defaultValue=""><option value="" disabled>Choose route</option>{routes.map((route) => <option key={route.id} value={route.id}>{route.name}</option>)}</select></label>
      <label className="text-sm font-bold">Bus<select required name="bus" className="input mt-2" defaultValue=""><option value="" disabled>{readyBuses.length ? "Choose bus" : "No bus with approved documents yet"}</option>{readyBuses.map((bus) => <option key={bus.id} value={bus.id}>{bus.registration_number}</option>)}</select></label>
      <label className="text-sm font-bold">Departure (Harare time)<input required name="departs_at" type="datetime-local" className="input mt-2" /></label>
      <div className="grid grid-cols-[1fr_auto] gap-3"><label className="text-sm font-bold">Fare per seat<input required name="fare" type="number" min={0} step="0.01" className="input mt-2" /></label><label className="text-sm font-bold">Currency<select name="currency" className="input mt-2">{currencies.map((currency) => <option key={currency}>{currency}</option>)}</select></label></div>
      <div className="flex items-end"><button disabled={!readyBuses.length} className={primaryButton}>Publish trip</button></div>
    </form>}
    <div className="mt-6 overflow-x-auto"><table className="w-full text-left text-sm"><thead className="bg-slate-50 text-xs uppercase text-slate-500"><tr><th className="p-3">Departs</th><th className="p-3">Route</th><th className="p-3">Bus</th><th className="p-3">Price</th><th className="p-3">Bookings</th><th className="p-3">Status</th><th className="p-3"></th></tr></thead><tbody>
      {trips.map((trip) => <tr key={trip.id} className="border-t border-slate-100">
        <td className="p-3 font-bold">{formatHarare(trip.departs_at)}</td>
        <td className="p-3">{trip.route?.name ?? "—"}</td>
        <td className="p-3">{trip.bus?.registration_number ?? "—"}</td>
        <td className="p-3 font-bold">{trip.currency} {Number(trip.base_fare).toFixed(2)}</td>
        <td className="p-3">{trip.confirmed_passengers}</td>
        <td className="p-3 capitalize">{trip.status.replaceAll("_", " ")}</td>
        <td className="p-3"><div className="flex justify-end gap-2">
          {trip.status === "draft" && <button className={quietButton} onClick={() => run(async () => { await apiRequest(`/trips/${trip.id}/publication`, { method: "POST" }); return "Trip published."; })}>Publish</button>}
          {(sellableStatuses.has(trip.status) || trip.status === "draft") && <button className={quietButton} onClick={() => setEditing({ trip, mode: "price" })}>Change price</button>}
          {!["departed", "arrived", "completed", "cancelled"].includes(trip.status) && <button className={`${quietButton} text-red-700`} onClick={() => setEditing({ trip, mode: "cancel" })}>Cancel</button>}
        </div></td>
      </tr>)}
    </tbody></table>{!trips.length && <p className="p-8 text-center text-sm text-slate-500">No upcoming trips. Publish a timetable or add a trip.</p>}</div>
    {editing && <div className="fixed inset-0 z-20 grid place-items-center bg-slate-950/60 p-5"><form onSubmit={saveEdit} className="w-full max-w-md rounded-3xl bg-white p-7">
      <h2 className="text-2xl font-black">{editing.mode === "price" ? "Change trip price" : "Cancel trip"}</h2>
      <p className="mt-2 text-sm text-slate-500">{editing.trip.route?.name} · {formatHarare(editing.trip.departs_at)}</p>
      {editing.mode === "price"
        ? <label className="mt-5 block text-sm font-bold">New price ({editing.trip.currency})<input required autoFocus name="fare" type="number" min={0} step="0.01" defaultValue={Number(editing.trip.base_fare).toFixed(2)} className="input mt-2" /></label>
        : <label className="mt-5 block text-sm font-bold">Reason passengers will see<textarea required autoFocus name="reason" maxLength={1000} className="input mt-2 min-h-24" /></label>}
      <div className="mt-6 flex justify-end gap-3"><button type="button" onClick={() => setEditing(null)} className="rounded-xl border border-slate-200 px-5 py-3 font-bold">Close</button><button className={editing.mode === "price" ? primaryButton : "rounded-xl bg-red-700 px-5 py-3 text-sm font-bold text-white"}>{editing.mode === "price" ? "Save price" : "Cancel trip"}</button></div>
    </form></div>}
  </section>;
}
