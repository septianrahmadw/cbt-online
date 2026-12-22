import { Link, router } from '@inertiajs/react';
import { ArrowLeft, BookOpen, Pencil, Plus, Trash2 } from 'lucide-react';
import { AdminLayout } from '../../../layouts/AdminLayout';
import { MathText } from '../../../components/MathText';
import { Badge, Card, EmptyState } from '../../../components/ui';
import { moduleColorLabel, moduleGradient, moduleTone } from '../../../lib/moduleColors';

interface Topic {
    id: number;
    name: string;
    code: string;
    description: string | null;
    sort_order: number;
    is_active: boolean;
    questions_count: number;
    easy_count: number;
    medium_count: number;
    hard_count: number;
}

interface ShowModule {
    id: number; name: string; code: string; color: string; sort_order: number; is_active: boolean; description: string | null;
    questions_count: number; topics_count: number; easy_count: number; medium_count: number; hard_count: number; single_count: number; multiple_count: number;
}
interface ModuleQuestion { id: number; question_number: number; type?: string; difficulty?: string | null; passage?: string | null; question_text: string; options_count: number; topic: { id: number; name: string; code: string } | null; }

export default function ModuleShow({ module, topics, questions }: { module: ShowModule; topics: Topic[]; questions: ModuleQuestion[] }) {
    const removeTopic = (topic: Topic) => {
        if (window.confirm(`Hapus topik ${topic.name}? Soal di topik ini tidak ikut dihapus.`)) {
            router.delete(`/admin/modules/${module.id}/topics/${topic.id}`, { preserveScroll: true });
        }
    };
    const excerpt = (text: string) => (text.length > 160 ? `${text.slice(0, 160).trimEnd()}…` : text);

    return (
        <AdminLayout
            title={module.name}
            subtitle={`${module.code} · ${module.topics_count} topik · ${module.questions_count} soal`}
            actions={<Link href={`/admin/modules/${module.id}/edit`} className="btn-primary text-xs sm:text-sm">Edit Modul</Link>}
        >
            <div className="mb-6 flex items-center justify-between gap-3">
                <Link href="/admin/modules" className="inline-flex items-center gap-1.5 text-sm font-semibold text-brand-600 hover:text-brand-700 dark:text-brand-300">
                    <ArrowLeft size={15} /> Kembali ke Modul
                </Link>
                <Badge tone={moduleTone(module.color)}>{moduleColorLabel(module.color)}</Badge>
            </div>

            <div className="mb-6 grid grid-cols-1 gap-5 lg:grid-cols-3">
                <Card>
                    <p className="mb-2 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400">Ringkasan Bank Soal</p>
                    <div className="flex items-center gap-3">
                        <div className="flex h-12 w-12 items-center justify-center rounded-xl text-white shadow-md" style={{ background: moduleGradient(module.color) }}>
                            <BookOpen size={22} />
                        </div>
                        <div>
                            <p className="text-2xl font-bold text-slate-900 dark:text-white">{module.questions_count}</p>
                            <p className="text-xs text-slate-500 dark:text-slate-400">Total soal di modul</p>
                        </div>
                    </div>
                    <div className="mt-4 grid grid-cols-3 gap-2 text-center">
                        <div className="rounded-lg bg-emerald-50 p-2 dark:bg-emerald-500/10"><p className="text-sm font-bold text-emerald-700 dark:text-emerald-300">{module.easy_count}</p><p className="text-[11px] text-emerald-600 dark:text-emerald-400">Mudah</p></div>
                        <div className="rounded-lg bg-amber-50 p-2 dark:bg-amber-500/10"><p className="text-sm font-bold text-amber-700 dark:text-amber-300">{module.medium_count}</p><p className="text-[11px] text-amber-600 dark:text-amber-400">Sedang</p></div>
                        <div className="rounded-lg bg-rose-50 p-2 dark:bg-rose-500/10"><p className="text-sm font-bold text-rose-700 dark:text-rose-300">{module.hard_count}</p><p className="text-[11px] text-rose-600 dark:text-rose-400">Sulit</p></div>
                    </div>
                    <p className="mt-3 border-t border-slate-100 pt-3 text-xs text-slate-500 dark:border-slate-800 dark:text-slate-400">PG ({module.single_count}) · PG Kompleks ({module.multiple_count})</p>
                </Card>

                <Card className="lg:col-span-2">
                    <div className="flex items-start justify-between gap-3">
                        <div>
                            <p className="text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400">Topik / Sub Modul</p>
                            <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">Setiap topik punya bank soal sendiri. Ujian bisa mengambil soal dari beberapa topik.</p>
                        </div>
                        <Link href={`/admin/modules/${module.id}/topics/create`} className="btn-primary shrink-0 px-3 py-2 text-xs"><Plus size={14} /> Tambah Topik</Link>
                    </div>
                    <div className="mt-4 space-y-3">
                        {topics.length === 0 ? <EmptyState>Belum ada topik. Tambahkan topik dulu, lalu isi soal per topik.</EmptyState> : topics.map((topic) => (
                            <div key={topic.id} className="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <p className="font-semibold text-slate-900 dark:text-white">{topic.name}</p>
                                            <Badge tone={topic.is_active ? 'green' : 'slate'}>{topic.is_active ? 'Aktif' : 'Nonaktif'}</Badge>
                                            <span className="font-mono text-xs text-slate-500">{topic.code}</span>
                                        </div>
                                        {topic.description && <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">{topic.description}</p>}
                                        <div className="mt-2 flex flex-wrap gap-2 text-xs">
                                            <Badge tone="blue">{topic.questions_count} soal</Badge>
                                            <Badge tone="green">Mudah {topic.easy_count}</Badge>
                                            <Badge tone="yellow">Sedang {topic.medium_count}</Badge>
                                            <Badge tone="red">Sulit {topic.hard_count}</Badge>
                                        </div>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        <Link href={`/admin/questions/create?module_id=${module.id}&topic_id=${topic.id}`} className="btn-secondary px-2.5 py-1.5 text-xs"><Plus size={13} /> Soal</Link>
                                        <Link href={`/admin/questions?module_id=${module.id}&topic_id=${topic.id}`} className="btn-secondary px-2.5 py-1.5 text-xs">Lihat Soal</Link>
                                        <Link href={`/admin/modules/${module.id}/topics/${topic.id}/edit`} className="btn-ghost px-2.5 py-1.5 text-xs text-slate-600 dark:text-slate-300"><Pencil size={13} /></Link>
                                        <button type="button" onClick={() => removeTopic(topic)} className="btn-ghost px-2.5 py-1.5 text-xs text-rose-600 dark:text-rose-400"><Trash2 size={13} /></button>
                                    </div>
                                </div>
                            </div>
                        ))}
                    </div>
                </Card>
            </div>

            <Card className="overflow-hidden p-0">
                <div className="border-b border-slate-100 px-5 py-4 dark:border-slate-800">
                    <h3 className="text-base font-bold text-slate-900 dark:text-white">Contoh/Daftar Soal Modul</h3>
                    <p className="text-sm text-slate-500 dark:text-slate-400">Menampilkan sampai 150 soal terbaru dalam modul ini.</p>
                </div>
                <div className="divide-y divide-slate-100 dark:divide-slate-800">
                    {questions.length === 0 ? <div className="p-8"><EmptyState>Belum ada soal di modul ini.</EmptyState></div> : questions.map((question) => (
                        <div key={question.id} className="flex items-start justify-between gap-4 px-5 py-4">
                            <div className="min-w-0 flex-1">
                                <div className="mb-1.5 flex flex-wrap items-center gap-2">
                                    <span className="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-brand-100 text-xs font-bold text-brand-700 dark:bg-brand-500/20 dark:text-brand-300">{question.question_number}</span>
                                    {question.topic && <Badge tone="slate">{question.topic.name}</Badge>}
                                    {question.difficulty && <Badge tone={question.difficulty === 'mudah' ? 'green' : question.difficulty === 'sedang' ? 'yellow' : 'red'}>{question.difficulty}</Badge>}
                                </div>
                                <div className="text-sm font-medium text-slate-900 dark:text-slate-100"><MathText text={excerpt(question.question_text)} /></div>
                                <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">{question.options_count} opsi</p>
                            </div>
                            <Link href={`/admin/questions/${question.id}/edit`} className="shrink-0 text-xs font-semibold text-brand-600 hover:text-brand-700 dark:text-brand-300">Edit Soal</Link>
                        </div>
                    ))}
                </div>
            </Card>
        </AdminLayout>
    );
}
