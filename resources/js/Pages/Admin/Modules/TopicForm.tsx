import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Save } from 'lucide-react';
import { AdminLayout } from '../../../layouts/AdminLayout';
import { Button, Card, Input, Label, Textarea } from '../../../components/ui';

interface ModulePayload { id: number; name: string; code: string }
interface TopicData { id: number; name: string; code: string; description: string | null; sort_order: number; is_active: boolean }

export default function TopicForm({ module, topic, nextSortOrder }: { module: ModulePayload; topic: TopicData | null; nextSortOrder: number | null }) {
    const form = useForm({
        name: topic?.name ?? '',
        code: topic?.code ?? '',
        description: topic?.description ?? '',
        sort_order: topic?.sort_order ?? nextSortOrder ?? 0,
        is_active: topic?.is_active ?? true,
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (topic) form.put(`/admin/modules/${module.id}/topics/${topic.id}`);
        else form.post(`/admin/modules/${module.id}/topics`);
    };

    return (
        <AdminLayout
            title={topic ? 'Edit Topik' : 'Tambah Topik'}
            subtitle={`Modul: ${module.name} · Topik berisi bank soal`}
            actions={<Link href={`/admin/modules/${module.id}`} className="inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"><ArrowLeft size={16} /> Kembali ke Modul</Link>}
        >
            <form onSubmit={submit}>
                <Card className="max-w-2xl space-y-4">
                    <div>
                        <Label htmlFor="name">Nama Topik <span className="text-rose-500">*</span></Label>
                        <Input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} placeholder="mis. Subnetting" required />
                        {form.errors.name && <p className="mt-1 text-xs text-rose-600 dark:text-rose-400">{form.errors.name}</p>}
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <Label htmlFor="code">Kode Topik <span className="text-rose-500">*</span></Label>
                            <Input id="code" value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} placeholder="subnetting" required />
                            <p className="mt-1 text-xs text-slate-500">Huruf kecil, angka, strip/underscore.</p>
                            {form.errors.code && <p className="mt-1 text-xs text-rose-600 dark:text-rose-400">{form.errors.code}</p>}
                        </div>
                        <div>
                            <Label htmlFor="sort_order">Urutan</Label>
                            <Input id="sort_order" type="number" min={0} value={form.data.sort_order} onChange={(e) => form.setData('sort_order', Number(e.target.value))} />
                        </div>
                    </div>
                    <div>
                        <Label htmlFor="description">Deskripsi</Label>
                        <Textarea id="description" rows={3} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} placeholder="Cakupan materi topik ini..." />
                    </div>
                    <label className="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                        <input type="checkbox" checked={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} className="h-4 w-4 rounded border-slate-300 text-brand-600" />
                        Topik aktif
                    </label>
                    <div className="flex justify-end gap-2 pt-2">
                        <Link href={`/admin/modules/${module.id}`} className="btn-secondary">Batal</Link>
                        <Button type="submit" disabled={form.processing}><Save size={16} /> {form.processing ? 'Menyimpan...' : 'Simpan'}</Button>
                    </div>
                </Card>
            </form>
        </AdminLayout>
    );
}
