import { useMemo, useState } from "react";
import { ChevronLeft, ChevronRight } from "lucide-react";

/* ── Pagination partagée (règle globale du projet) ─────────────────────────
   Aucune liste/flux ne doit s'afficher en bloc complet : 5 à 10 éléments par
   page selon le contexte. Deux usages :

   1. Découpage client-side avec le hook `useClientPagination` :

        const { pageItems, page, perPage, setPerPage, setPage, totalPages } =
            useClientPagination(items, 10);
        // ... afficher pageItems, puis :
        <Pagination
            page={page}
            totalPages={totalPages}
            totalItems={items.length}
            from={(page - 1) * perPage + 1}
            to={Math.min(page * perPage, items.length)}
            onChange={setPage}
            noun="membres"
        />

   2. Pagination serveur (Inertia `paginate()`) : passer directement
      `page={links.current_page}`, `totalPages={links.last_page}`,
      `totalItems={total}` et recharger via router.visit dans `onChange`.

   Le composant ne rend rien quand il n'y qu'une seule page : les petites
   listes restent propres sans paginateur inutile.
   ──────────────────────────────────────────────────────────────────────── */

export function useClientPagination(items, perPage = 10) {
    // Mémoïsé pour garder une référence stable entre les rendus (le
    // conditionnel recalculait un nouveau tableau à chaque rendu).
    const list = useMemo(() => (Array.isArray(items) ? items : []), [items]);
    const [page, setPage] = useState(1);
    const [size, setSize] = useState(perPage);

    const totalPages = Math.max(1, Math.ceil(list.length / size));

    // On reste dans les limites si la liste rétrécit (filtre, rechargement).
    const safePage = Math.min(page, totalPages);

    const pageItems = useMemo(
        () => list.slice((safePage - 1) * size, safePage * size),
        [list, safePage, size],
    );

    return {
        pageItems,
        page: safePage,
        perPage: size,
        totalPages,
        setPage: (next) => setPage(Math.min(Math.max(1, next), totalPages)),
        setPerPage: (next) => {
            setSize(next);
            setPage(1);
        },
    };
}

const styles = {
    wrap: {
        display: "flex",
        flexDirection: "column",
        alignItems: "center",
        gap: 10,
        paddingTop: 12,
        paddingBottom: 4,
    },
    counter: { fontSize: 13, color: "#64748b" },
    counterStrong: { fontWeight: 700, color: "#334155" },
    row: { display: "flex", alignItems: "center", gap: 6, flexWrap: "wrap", justifyContent: "center" },
    btn: {
        minWidth: 36,
        height: 36,
        padding: "0 10px",
        display: "inline-flex",
        alignItems: "center",
        justifyContent: "center",
        borderRadius: 10,
        border: "1px solid #cbd5e1",
        background: "#fff",
        color: "#334155",
        fontSize: 13,
        fontWeight: 600,
        cursor: "pointer",
        transition: "all .15s ease",
        fontFamily: "inherit",
    },
    btnActive: {
        background: "#0f172a",
        borderColor: "#0f172a",
        color: "#fff",
    },
    btnDisabled: {
        background: "#f1f5f9",
        borderColor: "#e2e8f0",
        color: "#94a3b8",
        cursor: "not-allowed",
    },
    ellipsis: {
        width: 28,
        textAlign: "center",
        color: "#94a3b8",
        fontWeight: 700,
        userSelect: "none",
    },
};

function buildPages(currentPage, totalPages) {
    if (totalPages <= 7) {
        return Array.from({ length: totalPages }, (_, i) => i + 1);
    }
    const pages = [1];
    if (currentPage > 3) pages.push("…");
    for (
        let i = Math.max(2, currentPage - 1);
        i <= Math.min(totalPages - 1, currentPage + 1);
        i += 1
    ) {
        pages.push(i);
    }
    if (currentPage < totalPages - 2) pages.push("…");
    pages.push(totalPages);
    return pages;
}

export default function Pagination({
    page = 1,
    totalPages = 1,
    totalItems = 0,
    from = 0,
    to = 0,
    onChange,
    noun = "éléments",
    hideWhenSingle = true,
}) {
    if (hideWhenSingle && totalPages <= 1) return null;

    const pages = buildPages(page, totalPages);

    return (
        <nav style={styles.wrap} aria-label="Pagination">
            {totalItems > 0 && (
                <p style={styles.counter}>
                    Affichage{" "}
                    <span style={styles.counterStrong}>
                        {from}–{to}
                    </span>{" "}
                    sur <span style={styles.counterStrong}>{totalItems}</span>{" "}
                    {noun}
                </p>
            )}
            <div style={styles.row}>
                <button
                    type="button"
                    style={{
                        ...styles.btn,
                        ...(page <= 1 ? styles.btnDisabled : null),
                    }}
                    disabled={page <= 1}
                    onClick={() => onChange(page - 1)}
                    title="Page précédente"
                    aria-label="Page précédente"
                >
                    <ChevronLeft size={15} aria-hidden="true" />
                </button>

                {pages.map((p, idx) =>
                    p === "…" ? (
                        <span key={`ellipsis-${idx}`} style={styles.ellipsis}>
                            …
                        </span>
                    ) : (
                        <button
                            key={p}
                            type="button"
                            style={{
                                ...styles.btn,
                                ...(p === page ? styles.btnActive : null),
                            }}
                            aria-current={p === page ? "page" : undefined}
                            onClick={() => onChange(p)}
                        >
                            {p}
                        </button>
                    ),
                )}

                <button
                    type="button"
                    style={{
                        ...styles.btn,
                        ...(page >= totalPages ? styles.btnDisabled : null),
                    }}
                    disabled={page >= totalPages}
                    onClick={() => onChange(page + 1)}
                    title="Page suivante"
                    aria-label="Page suivante"
                >
                    <ChevronRight size={15} aria-hidden="true" />
                </button>
            </div>
        </nav>
    );
}