"use client";

import { FormEvent, useCallback, useEffect, useState } from "react";
import { apiRequest, errorText, openProtectedFile } from "@/lib/api-client";

type Station = { id: number; name: string; city: string; type: string; active: boolean; latitude: string | null; longitude: string | null; contact_information: { phone?: string; address?: string } | null };
type PendingDocument = { id: number; document_type: string; code: string | null; issued_on: string | null; expires_on: string | null; created_at: string; bus: { registration_number: string; model: string; company: { name: string } | null } | null };

const stationTypes = [["bus_station", "Bus station / terminus"], ["terminal", "Coach terminal"], ["pickup_point", "Pick-up point"], ["dropoff_point", "Drop-off point"], ["border_post", "Border post"]] as const;
const card = "mt-8 rounded-3xl bg-white p-6 shadow-sm lg:p-7";
const primaryButton = "rounded-xl bg-[#ef5b35] px-5 py-3 text-sm font-bold text-white";
const quietButton = "rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-bold hover:bg-slate-50";

export default function NetworkAdministrationPage() {
  const [stations, setStations] = useState<Station[]>([]); const [documents, setDocuments] = useState<PendingDocument[]>([]);
  const [editing, setEditing] = useState<Station | "new" | null>(null); const [rejecting, setRejecting] = useState<PendingDocument | null>(null);
  const [message, setMessage] = useState<{ text: string; error?: boolean } | null>(null);

  const load = useCallback(async () => {
    try {
      const [stationPage, documentPage] = await Promise.all([apiRequest<{ data: Station[] }>("/management/terminals/records?per_page=100"), apiRequest<{ data: PendingDocument[] }>("/admin/bus-documents")]);
      setStations([...stationPage.data].sort((first, second) => first.city.localeCompare(second.city) || first.name.localeCompare(second.name))); setDocuments(documentPage.data);
    } catch (error) { setMessage({ text: errorText(error), error: true }); }
  }, []);
  useEffect(() => { queueMicrotask(load); }, [load]);

  async function run(action: () => Promise<string>) {
    try { setMessage({ text: await action() }); await load(); } catch (error) { setMessage({ text: errorText(error), error: true }); }
  }

  async function saveStation(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const optionalNumber = (key: string) => { const value = String(form.get(key) ?? "").trim(); return value ? Number(value) : null; };
    const phone = String(form.get("phone") ?? "").trim(); const address = String(form.get("address") ?? "").trim();
    const body = { name: String(form.get("name")).trim(), city: String(form.get("city")).trim(), country: "ZW", type: form.get("type"), latitude: optionalNumber("latitude"), longitude: optionalNumber("longitude"), contact_information: phone || address ? { phone: phone || undefined, address: address || undefined } : null };
    await run(async () => {
      if (editing === "new") await apiRequest("/management/terminals/records", { body: { ...body, active: true } });
      else if (editing) await apiRequest(`/management/terminals/records/${editing.id}`, { method: "PUT", body });
      setEditing(null);
      return `${body.name} saved.`;
    });
  }

  async function reject(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!rejecting) return;
    const reason = new FormData(event.currentTarget).get("reason");
    await run(async () => { await apiRequest(`/fleet/documents/${rejecting.id}/verification`, { method: "PATCH", body: { decision: "rejected", reason } }); setRejecting(null); return "Document rejected. The operator sees your reason on their fleet page."; });
  }

  const station = editing === "new" ? null : editing;

  return <main className="min-h-screen bg-[#eef2f1] text-slate-950">
    <header className="bg-[#0c312d] px-5 py-8 text-white lg:px-8"><div className="mx-auto max-w-7xl"><p className="text-xs font-black uppercase tracking-[.2em] text-[#ffce54]">Platform administration</p><h1 className="mt-2 text-3xl font-black">Stations & bus approvals</h1><p className="mt-2 max-w-3xl text-sm text-emerald-50/75">Stations are shared by every operator&apos;s routes. Buses can only run trips after you approve their insurance and permit.</p></div></header>
    <div className="mx-auto max-w-7xl px-5 pb-16 lg:px-8">
      {message && <p role="status" className={`mt-6 rounded-2xl p-4 text-sm ${message.error ? "bg-red-50 text-red-900" : "bg-emerald-50 text-emerald-900"}`}>{message.text}</p>}

      <section className={card}>
        <div><h2 className="text-xl font-black">Bus documents waiting for review</h2><p className="text-sm text-slate-500">Open the file, check it matches the bus and is in date, then approve or reject.</p></div>
        <div className="mt-5 grid gap-3">{documents.map((document) => <article key={document.id} className="grid gap-3 rounded-2xl border border-slate-100 p-5 md:grid-cols-[1fr_auto] md:items-center">
          <div><p className="text-xs font-bold uppercase tracking-[.14em] text-emerald-700">{document.bus?.company?.name ?? "Unknown operator"}</p><p className="mt-1 font-black capitalize">{document.document_type.replaceAll("_", " ")} · {document.bus?.registration_number}</p><p className="text-sm text-slate-500">Number {document.code ?? "—"} · {document.expires_on ? `expires ${document.expires_on.slice(0, 10)}` : "no expiry date given"} · uploaded {document.created_at.slice(0, 10)}</p></div>
          <div className="flex flex-wrap gap-2"><button className={quietButton} onClick={() => openProtectedFile(`/admin/bus-documents/${document.id}/file`).catch((error) => setMessage({ text: errorText(error), error: true }))}>Open file</button><button className="rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-bold text-white" onClick={() => run(async () => { await apiRequest(`/fleet/documents/${document.id}/verification`, { method: "PATCH", body: { decision: "approved" } }); return "Document approved."; })}>Approve</button><button className={`${quietButton} text-red-700`} onClick={() => setRejecting(document)}>Reject</button></div>
        </article>)}{!documents.length && <p className="rounded-2xl bg-slate-50 p-6 text-center text-sm text-slate-500">Nothing to review.</p>}</div>
      </section>

      <section className={card}>
        <div className="flex flex-wrap items-center justify-between gap-4"><div><h2 className="text-xl font-black">Stations</h2><p className="text-sm text-slate-500">Bus termini, pick-up points and border posts operators can use in routes.</p></div><button onClick={() => setEditing("new")} className={primaryButton}>Add station</button></div>
        <div className="mt-6 overflow-x-auto"><table className="w-full text-left text-sm"><thead className="bg-slate-50 text-xs uppercase text-slate-500"><tr><th className="p-3">Station</th><th className="p-3">City</th><th className="p-3">Type</th><th className="p-3">Map position</th><th className="p-3">Status</th><th className="p-3"></th></tr></thead><tbody>
          {stations.map((item) => <tr key={item.id} className="border-t border-slate-100">
            <td className="p-3 font-bold">{item.name}{item.contact_information?.phone ? <span className="block text-xs font-normal text-slate-500">{item.contact_information.phone}</span> : null}</td>
            <td className="p-3">{item.city}</td>
            <td className="p-3">{stationTypes.find(([value]) => value === item.type)?.[1] ?? item.type}</td>
            <td className="p-3 text-slate-500">{item.latitude && item.longitude ? `${Number(item.latitude).toFixed(4)}, ${Number(item.longitude).toFixed(4)}` : "Not set"}</td>
            <td className="p-3"><span className={`rounded-full px-3 py-1 text-xs font-bold ${item.active ? "bg-emerald-50 text-emerald-800" : "bg-slate-100 text-slate-600"}`}>{item.active ? "Active" : "Hidden"}</span></td>
            <td className="p-3"><div className="flex justify-end gap-2"><button className={quietButton} onClick={() => setEditing(item)}>Edit</button><button className={quietButton} onClick={() => run(async () => { await apiRequest(`/management/terminals/records/${item.id}`, { method: "PUT", body: { active: !item.active } }); return `${item.name} ${item.active ? "hidden from passengers and operators" : "is visible again"}.`; })}>{item.active ? "Hide" : "Show"}</button></div></td>
          </tr>)}
        </tbody></table>{!stations.length && <p className="p-8 text-center text-sm text-slate-500">No stations yet.</p>}</div>
      </section>
    </div>

    {editing && <div className="fixed inset-0 z-20 grid place-items-center overflow-y-auto bg-slate-950/60 p-5"><form onSubmit={saveStation} className="grid w-full max-w-xl gap-4 rounded-3xl bg-white p-7 md:grid-cols-2">
      <h2 className="text-2xl font-black md:col-span-2">{station ? `Edit ${station.name}` : "Add station"}</h2>
      <label className="text-sm font-bold">Station name<input required name="name" defaultValue={station?.name} className="input mt-2" /></label>
      <label className="text-sm font-bold">City / town<input required name="city" defaultValue={station?.city} className="input mt-2" /></label>
      <label className="text-sm font-bold md:col-span-2">Type<select name="type" defaultValue={station?.type ?? "bus_station"} className="input mt-2">{stationTypes.map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label>
      <label className="text-sm font-bold">Latitude (optional)<input name="latitude" type="number" step="any" min={-23} max={-15} defaultValue={station?.latitude ?? ""} className="input mt-2" /></label>
      <label className="text-sm font-bold">Longitude (optional)<input name="longitude" type="number" step="any" min={25} max={34} defaultValue={station?.longitude ?? ""} className="input mt-2" /></label>
      <label className="text-sm font-bold">Phone (optional)<input name="phone" type="tel" defaultValue={station?.contact_information?.phone ?? ""} className="input mt-2" /></label>
      <label className="text-sm font-bold">Address (optional)<input name="address" defaultValue={station?.contact_information?.address ?? ""} className="input mt-2" /></label>
      <p className="text-xs text-slate-500 md:col-span-2">Map position lets the system work out route distances. Copy it from a map app by long-pressing the station.</p>
      <div className="flex justify-end gap-3 md:col-span-2"><button type="button" onClick={() => setEditing(null)} className="rounded-xl border border-slate-200 px-5 py-3 font-bold">Cancel</button><button className={primaryButton}>Save station</button></div>
    </form></div>}

    {rejecting && <div className="fixed inset-0 z-20 grid place-items-center bg-slate-950/60 p-5"><form onSubmit={reject} className="w-full max-w-md rounded-3xl bg-white p-7"><h2 className="text-2xl font-black">Reject document</h2><p className="mt-2 text-sm text-slate-500">{rejecting.bus?.registration_number} · {rejecting.document_type}</p><label className="mt-5 block text-sm font-bold">Reason the operator will see<textarea required autoFocus name="reason" maxLength={2000} className="input mt-2 min-h-24" placeholder="e.g. Policy expired, please upload the current certificate." /></label><div className="mt-6 flex justify-end gap-3"><button type="button" onClick={() => setRejecting(null)} className="rounded-xl border border-slate-200 px-5 py-3 font-bold">Cancel</button><button className="rounded-xl bg-red-700 px-5 py-3 text-sm font-bold text-white">Reject</button></div></form></div>}
  </main>;
}
