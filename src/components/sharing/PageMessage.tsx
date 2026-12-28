/** One thing to say, on a page of its own that somebody opened from outside. */
export function PageMessage({ title, children }: { title: string; children: React.ReactNode }) {
    return (
        <div className="mx-auto flex min-h-[70vh] max-w-xl flex-col justify-center px-6 py-16">
            <h1 className="m-0 text-3xl font-bold fl-text-text">{title}</h1>
            <div className="mt-3 text-base leading-relaxed fl-text-muted">{children}</div>
        </div>
    );
}
