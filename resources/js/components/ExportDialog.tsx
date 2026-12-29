import { useState } from 'react';
import type { Values } from '@/components/records';
import { Modal } from '@/components/ui';
import { useApp } from '@/lib/app';

const exportColumns = ['id', 'full_name', 'full_name_latin', 'father_name', 'gender', 'date_of_birth', 'mobile', 'whatsapp', 'landline', 'email', 'city', 'area', 'address', 'category', 'status', 'registration_no', 'admission_year', 'department', 'branch', 'course', 'class', 'session', 'designation', 'graduation_year', 'certificate_no', 'occupation', 'organisation', 'country'];
const exportDefault = ['full_name', 'father_name', 'mobile', 'category', 'status', 'registration_no', 'department', 'branch'];

/** Downloads the people in the current list, with the chosen columns. */
export default function ExportDialog({ total, filters, onClose, also = [] }: { total: number; filters: Values; onClose: () => void; also?: string[] }) {
    const { t } = useApp();
    const [chosen, setChosen] = useState([...exportDefault, ...also]);

    return (
        <Modal title={`${t.exportExcel} (${total})`} onClose={onClose}>
            <p className="muted mb-4">{t.exportHelp}</p>
            <div className="grid gap-2 sm:grid-cols-3">
                {exportColumns.map((c) => (
                    <label key={c} className="flex items-center gap-2"><input type="checkbox" checked={chosen.includes(c)} onChange={(e) => setChosen(e.target.checked ? [...chosen, c] : chosen.filter((x) => x !== c))} />{t.importFields[c]}</label>
                ))}
            </div>
            <div className="mt-5 flex justify-end gap-3">
                <button type="button" className="btn btn-outline" onClick={onClose}>{t.cancel}</button>
                {chosen.length > 0 && <a className="btn" href={`/people/export?${new URLSearchParams([...Object.entries(filters), ...chosen.map((c) => ['columns[]', c])])}`} onClick={onClose}>{t.download}</a>}
            </div>
        </Modal>
    );
}
