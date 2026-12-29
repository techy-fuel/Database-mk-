import { Link } from '@inertiajs/react';
import { useEffect, useId, useRef, type InputHTMLAttributes, type ReactNode, type SelectHTMLAttributes, type TextareaHTMLAttributes } from 'react';
import { useApp, type Paginated, type Unit } from '@/lib/app';

/** Keeps emails, numbers and addresses readable inside right-to-left text. */
export const Ltr = ({ children }: { children: ReactNode }) => <bdi dir="ltr">{children}</bdi>;

export function UnitName({ unit }: { unit: Unit }) {
    const { unitName } = useApp();
    const text = unitName(unit);
    const urdu = text === unit.name_ur;

    return (
        <bdi lang={urdu ? 'ur' : 'en'} style={urdu ? { fontFamily: 'var(--font-ui-ur)' } : undefined}>
            {text}
        </bdi>
    );
}

type FieldProps = { label: string; error?: string; help?: string };

export function Field({ label, error, help, ...input }: FieldProps & InputHTMLAttributes<HTMLInputElement>) {
    const id = useId();

    return (
        <div>
            <label htmlFor={id} className="mb-1 block">{label}</label>
            <input id={id} className="field" aria-invalid={!!error} aria-describedby={`${id}-note`} {...input} />
            <Note id={`${id}-note`} error={error} help={help} />
        </div>
    );
}

export function Select({ label, error, help, children, ...select }: FieldProps & SelectHTMLAttributes<HTMLSelectElement>) {
    const id = useId();

    return (
        <div className="min-w-0">
            <label htmlFor={id} className="mb-1 block">{label}</label>
            <select id={id} className="field" aria-invalid={!!error} aria-describedby={`${id}-note`} {...select}>{children}</select>
            <Note id={`${id}-note`} error={error} help={help} />
        </div>
    );
}

function Note({ id, error, help }: { id: string; error?: string; help?: string }) {
    return (
        <div id={id}>
            {error ? <p role="alert" className="mt-1 text-[var(--color-error)]">{error}</p> : help && <p className="muted mt-1">{help}</p>}
        </div>
    );
}

export function TextArea({ label, error, help, ...input }: FieldProps & TextareaHTMLAttributes<HTMLTextAreaElement>) {
    const id = useId();

    return (
        <div>
            <label htmlFor={id} className="mb-1 block">{label}</label>
            <textarea id={id} rows={3} className="field" aria-invalid={!!error} aria-describedby={`${id}-note`} {...input} />
            <Note id={`${id}-note`} error={error} help={help} />
        </div>
    );
}

/** A form in a window over the page. Closing it, also with Escape, discards the input. */
export function Modal({ title, onClose, children }: { title: string; onClose: () => void; children: ReactNode }) {
    const ref = useRef<HTMLDialogElement>(null);
    useEffect(() => ref.current?.showModal(), []);

    return (
        <dialog ref={ref} onClose={onClose} aria-label={title} className="card max-h-[90vh] w-[min(44rem,calc(100vw-2rem))] overflow-y-auto p-6">
            <h2 className="mb-4">{title}</h2>
            {children}
        </dialog>
    );
}

export function Submit({ busy, children }: { busy: boolean; children: ReactNode }) {
    const { t } = useApp();

    return <button className="btn" disabled={busy}>{busy ? t.saving : children}</button>;
}

export function Card({ title, children }: { title?: string; children: ReactNode }) {
    return (
        <section className="card p-5">
            {title && <h2 className="mb-3">{title}</h2>}
            {children}
        </section>
    );
}

export function ConfirmDialog(props: { open: boolean; title: string; text: string; danger?: boolean; busy?: boolean; onConfirm: () => void; onClose: () => void }) {
    const { t } = useApp();
    const ref = useRef<HTMLDialogElement>(null);

    useEffect(() => {
        if (props.open) ref.current?.showModal();
        else ref.current?.close();
    }, [props.open]);

    return (
        <dialog ref={ref} onClose={props.onClose} aria-label={props.title} className="card w-[min(28rem,calc(100vw-2rem))] p-6">
            <h2 className="mb-2">{props.title}</h2>
            <p className="mb-5">{props.text}</p>
            <div className="flex flex-wrap justify-end gap-3">
                <button type="button" className="btn btn-outline" onClick={props.onClose}>{t.cancel}</button>
                <button type="button" className={`btn ${props.danger ? 'btn-danger' : ''}`} disabled={props.busy} onClick={props.onConfirm}>{t.confirm}</button>
            </div>
        </dialog>
    );
}

export function Pagination<T>({ page }: { page: Paginated<T> }) {
    const { t } = useApp();
    if (page.last_page <= 1) return null;

    return (
        <nav aria-label={`${page.current_page} / ${page.last_page}`} className="flex flex-wrap items-center justify-between gap-3 p-4">
            <span className="muted"><Ltr>{page.from}–{page.to}</Ltr> {t.of} {page.total}</span>
            <span className="flex gap-2">
                {page.prev_page_url && <Link href={page.prev_page_url} className="btn btn-outline">{t.previous}</Link>}
                {page.next_page_url && <Link href={page.next_page_url} className="btn btn-outline">{t.next}</Link>}
            </span>
        </nav>
    );
}

export const Empty = ({ children }: { children: ReactNode }) => <p className="muted p-8 text-center">{children}</p>;
