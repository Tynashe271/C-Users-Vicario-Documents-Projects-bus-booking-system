"use client";

import Link from "next/link";
import { FormEvent, useCallback, useEffect, useState } from "react";
import { apiRequest, errorText } from "@/lib/api-client";

type BusDocument = { id: number; document_type: string; code: string | null; status: string; expires_on: string | null; rejection_reason: string | null };
type Bus = { id: number; registration_number: string; model: string; class: string; status: string; seat_capacity: number; seats_count: number; mileage_km: number; manufacturing_year: number | null; documents: BusDocument[] };
type Dashboard = { fleet_total: number; by_status: Record<string, number>; expiring_documents: unknown[]; overdue_maintenance: unknown[] };

const documentTypes = [["insurance", "Insurance"], ["permit", "Operator / route permit"], ["roadworthiness", "Certificate of fitness"], ["registration", "Registration book"]] as const;
const documentStatusStyle: Record<string, string> = { approved: "bg-emerald-50 text-emerald-800", pending: "bg-amber-50 text-amber-800", rejected: "bg-red-50 text-red-800" };

function requiredDocumentsApproved(bus: Bus): boolean {
  return ["insurance", "permit"].every((type) => bus.documents.some((document) => document.document_type === type && document.status === "approved" && (!document.expires_on || new Date(document.expires_on) > new Date())));
}

export default function FleetPage() {
  const [buses, setBuses] = useState<Bus[]>([]); const [dashboard, setDashboard] = useState<Dashboard | null>(null);
  const [maintenanceBus, setMaintenanceBus] = useState<Bus | null>(null); const [documentsBusId, setDocumentsBusId] = useState<number | null>(null); const [adding, setAdding] = useState(false);
  const [message, setMessage] = useState<{ text: string; error?: boolean } | null>(null); const [loading, setLoading] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const [fleet, summary] = await Promise.all([apiRequest<{ data: Bus[] }>("/fleet/buses"), apiRequest<Dashboard>("/fleet/dashboard")]);
      setBuses(fleet.data); setDashboard(summary);
    } catch (error) { setMessage({ text: errorText(error), error: true }); } finally { setLoading(false); }
  }, []);
  useEffect(() => { queueMicrotask(load); }, [load]);

  async function run(action: () => Promise<string>) {
    try { setMessage({ text: await action() }); await load(); } catch (error) { setMessage({ text: errorText(error), error: true }); }
  }

  async function addBus(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const year = String(form.get("year") ?? "").trim();
    await run(async () => {
      const bus = await apiRequest<Bus>("/fleet/buses", { body: { registration_number: String(form.get("registration")).trim().toUpperCase(), model: form.get("model"), class: form.get("class"), seat_capacity: Number(form.get("capacity")), seats_per_row: Number(form.get("per_row")), manufacturing_year: year ? Number(year) : null } });
      setAdding(false); setDocumentsBusId(bus.id);
      return `${bus.registration_number} added with ${bus.seats_count} seats. Upload its insurance and permit so it can be scheduled.`;
    });
  }

  async function scheduleMaintenance(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!maintenanceBus) return;
    const form = new FormData(event.currentTarget);
    await run(async () => {
      await apiRequest(`/fleet/buses/${maintenanceBus.id}/maintenance`, { body: { maintenance_type: form.get("type"), scheduled_at: form.get("date"), odometer_km: Number(form.get("odometer")), notes: form.get("notes") } });
      setMaintenanceBus(null);
      return `Maintenance scheduled for ${maintenanceBus.registration_number}.`;
    });
  }

  const documentsBus = buses.find((bus) => bus.id === documentsBusId) ?? null;

  return <main className="min-h-screen bg-[#eef2f1] text-slate-950"><header className="bg-[#0c312d] px-6 py-6 text-white"><div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-5"><div><p className="text-sm font-bold uppercase tracking-[.2em] text-emerald-300">Operator</p><h1 className="mt-1 text-3xl font-black">Fleet control</h1></div><Link href="/operator/routes" className="rounded-xl border border-white/20 px-4 py-2 text-sm font-bold">Routes, timetables & prices →</Link></div></header>
    <div className="mx-auto max-w-7xl px-6 py-8"><section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"><Metric label="Total fleet" value={dashboard?.fleet_total ?? 0} /><Metric label="Available" value={dashboard?.by_status.available ?? 0} /><Metric label="Documents expiring" value={dashboard?.expiring_documents.length ?? 0} alert /><Metric label="Maintenance overdue" value={dashboard?.overdue_maintenance.length ?? 0} alert /></section>
      {message && <div role="status" className={`mt-6 rounded-2xl p-4 text-sm ${message.error ? "bg-red-50 text-red-900" : "border border-emerald-200 bg-white"}`}>{message.text}</div>}
      <section className="mt-8 overflow-hidden rounded-3xl bg-white shadow-sm"><div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-6"><div><h2 className="text-xl font-black">Vehicles</h2><p className="text-sm text-slate-500">A bus can run trips once its insurance and permit are approved.</p></div><div className="flex gap-2"><button onClick={load} className="rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold">{loading ? "Loading…" : "Refresh"}</button><button onClick={() => setAdding(!adding)} className="rounded-xl bg-[#ef5b35] px-4 py-2 text-sm font-bold text-white">{adding ? "Close" : "Add bus"}</button></div></div>
        {adding && <form onSubmit={addBus} className="grid gap-4 border-b border-slate-100 bg-slate-50 p-6 md:grid-cols-3">
          <label className="text-sm font-bold">Registration number<input required name="registration" maxLength={30} placeholder="e.g. AEZ 1234" className="input mt-2" /></label>
          <label className="text-sm font-bold">Make and model<input required name="model" maxLength={100} placeholder="e.g. Yutong ZK6122H" className="input mt-2" /></label>
          <label className="text-sm font-bold">Class<select name="class" className="input mt-2"><option value="standard">Standard</option><option value="executive">Executive</option><option value="luxury">Luxury</option></select></label>
          <label className="text-sm font-bold">Passenger seats<input required name="capacity" type="number" min={1} max={100} className="input mt-2" /></label>
          <label className="text-sm font-bold">Seats per row<select name="per_row" defaultValue={4} className="input mt-2"><option value={2}>2 (1 + 1)</option><option value={3}>3 (2 + 1)</option><option value={4}>4 (2 + 2)</option><option value={5}>5 (3 + 2)</option></select></label>
          <label className="text-sm font-bold">Year built (optional)<input name="year" type="number" min={1950} max={new Date().getFullYear() + 1} className="input mt-2" /></label>
          <div className="md:col-span-3"><button className="rounded-xl bg-[#ef5b35] px-5 py-3 text-sm font-bold text-white">Save bus</button><span className="ml-3 text-xs text-slate-500">Seats are numbered 1A, 1B, … automatically.</span></div>
        </form>}
        <div className="overflow-x-auto"><table className="w-full text-left text-sm"><thead className="bg-slate-50 text-xs uppercase text-slate-500"><tr><th className="p-4">Vehicle</th><th className="p-4">Class</th><th className="p-4">Mileage</th><th className="p-4">Documents</th><th className="p-4">Status</th><th className="p-4"></th></tr></thead><tbody>{buses.map((bus) => <tr key={bus.id} className="border-t border-slate-100"><td className="p-4"><strong>{bus.registration_number}</strong><span className="block text-xs text-slate-500">{bus.model} {bus.manufacturing_year ? `· ${bus.manufacturing_year}` : ""}</span></td><td className="p-4 capitalize">{bus.class}<span className="block text-xs text-slate-500">{bus.seats_count || bus.seat_capacity} seats</span></td><td className="p-4">{Number(bus.mileage_km).toLocaleString()} km</td><td className="p-4">{requiredDocumentsApproved(bus) ? <span className="rounded-full bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-800">Ready to run</span> : <span className="rounded-full bg-amber-50 px-3 py-1 text-xs font-bold text-amber-800">Needs approved insurance & permit</span>}</td><td className="p-4"><span className={`rounded-full px-3 py-1 text-xs font-bold ${bus.status === "available" ? "bg-emerald-50 text-emerald-800" : bus.status === "under_maintenance" ? "bg-amber-50 text-amber-800" : "bg-slate-100 text-slate-700"}`}>{bus.status.replaceAll("_", " ")}</span></td><td className="p-4"><div className="flex justify-end gap-3"><button onClick={() => setDocumentsBusId(bus.id)} className="font-bold text-emerald-800">Documents</button><button onClick={() => setMaintenanceBus(bus)} className="font-bold text-emerald-800">Schedule service</button></div></td></tr>)}</tbody></table>{!buses.length && <p className="p-12 text-center text-slate-500">{loading ? "Loading fleet…" : "No buses yet. Add your first bus."}</p>}</div></section>
      {documentsBus && <DocumentsDialog bus={documentsBus} onClose={() => setDocumentsBusId(null)} run={run} />}
      {maintenanceBus && <div className="fixed inset-0 z-20 grid place-items-center bg-slate-950/60 p-5"><form onSubmit={scheduleMaintenance} className="w-full max-w-md rounded-3xl bg-white p-7"><p className="text-xs font-bold uppercase tracking-widest text-emerald-700">{maintenanceBus.registration_number}</p><h2 className="mt-2 text-2xl font-black">Schedule maintenance</h2><div className="mt-6 grid gap-4"><label className="text-sm font-bold">Maintenance type<select name="type" className="input mt-2"><option value="service">Service</option><option value="preventive">Preventive</option><option value="repair">Repair</option><option value="inspection">Inspection</option><option value="tyres">Tyres</option></select></label><label className="text-sm font-bold">Date and time<input required name="date" type="datetime-local" className="input mt-2" /></label><label className="text-sm font-bold">Odometer<input required name="odometer" type="number" min={maintenanceBus.mileage_km} defaultValue={maintenanceBus.mileage_km} className="input mt-2" /></label><label className="text-sm font-bold">Notes<textarea name="notes" className="input mt-2 min-h-24" /></label></div><div className="mt-6 flex justify-end gap-3"><button type="button" onClick={() => setMaintenanceBus(null)} className="rounded-xl border border-slate-200 px-5 py-3 font-bold">Cancel</button><button className="rounded-xl bg-[#ef5b35] px-5 py-3 font-bold text-white">Schedule</button></div></form></div>}
    </div></main>;
}

function DocumentsDialog({ bus, onClose, run }: { bus: Bus; onClose: () => void; run: (action: () => Promise<string>) => Promise<void> }) {
  async function upload(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const formElement = event.currentTarget; const form = new FormData(formElement);
    if (!form.get("issued_on")) form.delete("issued_on");
    if (!form.get("expires_on")) form.delete("expires_on");
    await run(async () => {
      await apiRequest(`/fleet/buses/${bus.id}/documents`, { body: form });
      formElement.reset();
      return "Document uploaded. The platform team will review it; you'll see the status here.";
    });
  }

  return <div className="fixed inset-0 z-20 grid place-items-center overflow-y-auto bg-slate-950/60 p-5"><div className="w-full max-w-2xl rounded-3xl bg-white p-7">
    <div className="flex items-start justify-between gap-4"><div><p className="text-xs font-bold uppercase tracking-widest text-emerald-700">{bus.registration_number}</p><h2 className="mt-1 text-2xl font-black">Bus documents</h2><p className="mt-1 text-sm text-slate-500">Insurance and a valid permit must be approved before this bus can run trips.</p></div><button onClick={onClose} className="rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold">Close</button></div>
    <ul className="mt-5 grid gap-2">{bus.documents.map((document) => <li key={document.id} className="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-slate-100 p-4 text-sm"><div><p className="font-bold capitalize">{document.document_type.replaceAll("_", " ")} <span className="font-normal text-slate-500">{document.code}</span></p><p className="text-xs text-slate-500">{document.expires_on ? `Expires ${document.expires_on.slice(0, 10)}` : "No expiry date"}{document.rejection_reason ? ` · Rejected: ${document.rejection_reason}` : ""}</p></div><span className={`rounded-full px-3 py-1 text-xs font-bold capitalize ${documentStatusStyle[document.status] ?? "bg-slate-100"}`}>{document.status}</span></li>)}{!bus.documents.length && <li className="rounded-2xl bg-slate-50 p-4 text-sm text-slate-500">No documents uploaded yet.</li>}</ul>
    <form onSubmit={upload} className="mt-6 grid gap-4 rounded-2xl bg-slate-50 p-5 md:grid-cols-2">
      <label className="text-sm font-bold">Document<select name="document_type" className="input mt-2">{documentTypes.map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label>
      <label className="text-sm font-bold">Policy / certificate number<input required name="code" maxLength={100} className="input mt-2" /></label>
      <label className="text-sm font-bold">Issued on (optional)<input name="issued_on" type="date" className="input mt-2" /></label>
      <label className="text-sm font-bold">Expires on<input name="expires_on" type="date" className="input mt-2" /></label>
      <label className="text-sm font-bold md:col-span-2">File (PDF, JPG or PNG, up to 10 MB)<input required name="document" type="file" accept=".pdf,.jpg,.jpeg,.png" className="input mt-2" /></label>
      <div className="md:col-span-2"><button className="rounded-xl bg-[#ef5b35] px-5 py-3 text-sm font-bold text-white">Upload for review</button></div>
    </form>
  </div></div>;
}

function Metric({ label, value, alert = false }: { label: string; value: number; alert?: boolean }) { return <div className={`rounded-3xl p-6 ${alert && value ? "bg-amber-100 text-amber-950" : "bg-white"}`}><p className="text-sm text-slate-500">{label}</p><p className="mt-2 text-4xl font-black">{value}</p></div>; }
