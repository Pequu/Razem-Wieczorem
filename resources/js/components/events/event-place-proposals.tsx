import { useForm } from '@inertiajs/react';
import { LoaderCircle, MapPin, Plus } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { eventPanel, eventPrimary, eventSecondary } from '@/lib/event-workspace';

export type PlaceOption = { id: number; name: string; description?: string | null };
const normalize = (value: string) => value.trim().replace(/\s+/g, ' ').toLocaleLowerCase('pl-PL');

export default function EventPlaceProposals({ places, storeUrl, isOpen }: { places?: PlaceOption[]; storeUrl?: string | null; isOpen: boolean }) {
    const [adding, setAdding] = useState(false);
    const form = useForm({ name: '', description: '' });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (!isOpen || form.processing) return;
        form.clearErrors();
        if (!form.data.name.trim()) { form.setError('name', 'Wpisz nazwę miejsca.'); return; }
        if (form.data.name.trim().length > 255) { form.setError('name', 'Nazwa miejsca może mieć maksymalnie 255 znaków.'); return; }
        if (places?.some((place) => normalize(place.name) === normalize(form.data.name))) { form.setError('name', 'Miejsce o tej nazwie jest już na liście.'); return; }
        if (form.data.description.length > 2000) { form.setError('description', 'Adres i wskazówki mogą mieć maksymalnie 2000 znaków.'); return; }
        if (!storeUrl) return;
        form.transform(({ name, description }) => ({ name: name.trim().replace(/\s+/g, ' '), description: description.trim() || null }));
        form.post(storeUrl, { preserveScroll: true, preserveUrl: true, onSuccess: () => { form.reset(); setAdding(false); } });
    }

    function cancel() { form.reset(); form.clearErrors(); setAdding(false); }

    return (
        <section aria-labelledby="event-places-heading" className={`${eventPanel} mt-4`}>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 id="event-places-heading" className="flex items-center gap-2 text-lg font-bold"><MapPin size={20} aria-hidden="true" className="text-[#ddc5ff]" />Proponowane miejsca</h2>
                {isOpen && !adding && <Button type="button" variant="outline" className={eventSecondary} onClick={() => setAdding(true)}><Plus aria-hidden="true" />Dodaj miejsce</Button>}
            </div>
            <p className="mt-2 text-sm leading-relaxed text-[#c6bad9]">Zaproponuj, gdzie chcecie się spotkać. Organizator wybierze miejsce podczas ustalania planu.</p>
            {places?.length ? <ul className="mt-4 grid gap-3 sm:grid-cols-2">{places.map((place) => <li key={place.id} className="min-w-0 rounded-xl border border-[#3b3152] bg-[#151225] p-4">
                <h3 className="text-sm font-semibold break-words">{place.name}</h3>
                {place.description && <p className="mt-2 text-sm leading-relaxed break-words whitespace-pre-wrap text-[#c6bad9]">{place.description}</p>}
            </li>)}</ul> : <p className="mt-4 rounded-xl border border-dashed border-[#4a3c62] p-4 text-sm text-[#c6bad9]">{places === undefined ? 'Lista propozycji miejsc nie jest jeszcze dostępna.' : 'Nie ma jeszcze propozycji miejsc.'}</p>}
            {!isOpen && <p className="mt-4 text-sm text-[#c6bad9]">Nowe miejsca można proponować podczas otwartego głosowania.</p>}
            {adding && isOpen && <form onSubmit={submit} aria-busy={form.processing} className="mt-5 space-y-4 border-t border-[#322b48] pt-5">
                <fieldset disabled={form.processing} className="min-w-0 space-y-4">
                    <div className="space-y-2">
                        <Label htmlFor="place-proposal-name">Nazwa miejsca</Label>
                        <Input id="place-proposal-name" autoFocus required maxLength={255} value={form.data.name} onChange={(e) => form.setData('name', e.currentTarget.value)} placeholder="Np. Kawiarnia Pod Kostką" aria-invalid={!!form.errors.name} aria-describedby={form.errors.name ? 'place-proposal-name-error' : undefined} className="border-[#4a3c62] bg-[#151225] dark:bg-[#151225]" />
                        <InputError id="place-proposal-name-error" message={form.errors.name} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="place-proposal-description">Adres lub wskazówki (opcjonalnie)</Label>
                        <textarea id="place-proposal-description" rows={3} maxLength={2000} value={form.data.description} onChange={(e) => form.setData('description', e.currentTarget.value)} placeholder="Ulica, miasto albo wskazówki, jak trafić na miejsce" aria-invalid={!!form.errors.description} aria-describedby="place-proposal-description-help place-proposal-description-error" className="w-full rounded-lg border border-[#4a3c62] bg-[#151225] px-3 py-2 text-sm text-[#f6f1ff] placeholder:text-[#9f91b6] focus-visible:ring-2 focus-visible:ring-[#ddc5ff] focus-visible:outline-none" />
                        <p id="place-proposal-description-help" className="text-xs text-[#c6bad9]">Maksymalnie 2000 znaków. {form.data.description.length}/2000</p>
                        <InputError id="place-proposal-description-error" message={form.errors.description} />
                    </div>
                </fieldset>
                {!storeUrl && <p className="text-sm text-[#c6bad9]">Zapisywanie propozycji miejsc nie jest jeszcze dostępne.</p>}
                <div className="flex flex-wrap justify-end gap-2">
                    <Button type="button" variant="outline" className={eventSecondary} disabled={form.processing} onClick={cancel}>Anuluj</Button>
                    <Button type="submit" className={eventPrimary} disabled={!storeUrl || !form.data.name.trim() || form.processing}>{form.processing ? <LoaderCircle aria-hidden="true" className="animate-spin" /> : <Plus aria-hidden="true" />}{form.processing ? 'Dodawanie…' : 'Dodaj miejsce'}</Button>
                </div>
            </form>}
            {form.recentlySuccessful && <p role="status" className="mt-3 text-sm text-[#a6e6cd]">Miejsce zostało dodane do propozycji.</p>}
        </section>
    );
}
