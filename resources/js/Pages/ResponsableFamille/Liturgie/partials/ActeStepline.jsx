import {
    AlertTriangle,
    Building,
    Check,
    ClipboardList,
    Cross,
    FileText,
    Globe,
    Send,
    Sparkles,
    XCircle,
} from "lucide-react";

const ICONES = {
    soumission: FileText,
    conducteur: ClipboardList,
    controle: ClipboardList,
    transmis: Send,
    bureau: Building,
    pasteur: Cross,
    publication: Globe,
    celebration: Sparkles,
    finalisation: Sparkles,
};

function IconeEtape({ etape, size }) {
    if (etape.etat === "done") return <Check size={size} />;
    if (etape.etat === "refused") return <XCircle size={size} />;
    if (etape.etat === "warning") return <AlertTriangle size={size} />;
    const Icone = ICONES[etape.key] || FileText;
    return <Icone size={size} />;
}

function texteAttente(etape) {
    if (etape.etat === "active") return etape.note || "En cours de traitement";
    if (etape.etat === "wait") return "En attente";
    return null;
}

/**
 * Stepline d'un acte.
 * - variante "compact" (carte) : frise horizontale, qui + date + motif sous chaque étape franchie ;
 * - variante "detail" (modale) : liste verticale avec rôle, date/heure complète et commentaire intégral.
 */
export default function ActeStepline({ steps = [], variante = "compact" }) {
    if (!steps.length) return null;

    if (variante === "detail") {
        return (
            <ol className="uf-vline">
                {steps.map((etape) => (
                    <li key={etape.key} className={`uf-vstep is-${etape.etat}`}>
                        <span className="uf-vdot">
                            <IconeEtape etape={etape} size={13} />
                        </span>
                        <div className="uf-vbody">
                            <div className="uf-vlabel">
                                {etape.label}
                                {etape.note && etape.etat !== "wait" && (
                                    <span className="uf-vnote">{etape.note}</span>
                                )}
                            </div>
                            {(etape.qui || etape.date) && (
                                <div className="uf-vmeta">
                                    {etape.qui && (
                                        <strong>
                                            {etape.qui}
                                            {etape.role ? ` · ${etape.role}` : ""}
                                        </strong>
                                    )}
                                    {etape.date && <span>{etape.date}</span>}
                                </div>
                            )}
                            {!etape.qui && !etape.date && texteAttente(etape) && (
                                <div className="uf-vwait">{texteAttente(etape)}</div>
                            )}
                            {etape.commentaire && (
                                <div className={`uf-vcomment ${etape.etat === "refused" || etape.etat === "warning" ? "is-alert" : ""}`}>
                                    « {etape.commentaire} »
                                </div>
                            )}
                        </div>
                    </li>
                ))}
            </ol>
        );
    }

    return (
        <div className="uf-track" role="list" aria-label="Avancement de la demande">
            {steps.map((etape, i) => {
                const suivante = steps[i + 1];
                const atteinte = (e) => Boolean(e) && e.etat !== "wait";
                const demiTrait = (e, masque) =>
                    masque ? "is-hidden" : e.etat === "refused" ? "is-refused" : atteinte(e) ? "is-done" : "";
                return (
                    <div key={etape.key} className={`uf-step is-${etape.etat}`} role="listitem">
                        <div className="uf-step-head">
                            <span className={`uf-half ${demiTrait(etape, i === 0)}`} />
                            <span className="uf-dot" title={etape.label}>
                                <IconeEtape etape={etape} size={11} />
                            </span>
                            <span className={`uf-half ${suivante ? demiTrait(suivante, false) : "is-hidden"}`} />
                        </div>
                        <div className="uf-step-lbl">{etape.label}</div>
                        {etape.qui && <div className="uf-step-who" title={etape.qui}>{etape.qui}</div>}
                        {etape.date && <div className="uf-step-date">{etape.date}</div>}
                        {!etape.qui && !etape.date && (etape.etat === "active" || etape.etat === "wait") && (
                            <div className="uf-step-wait">{etape.etat === "active" ? etape.note || "En cours" : "En attente"}</div>
                        )}
                        {etape.commentaire && (etape.etat === "refused" || etape.etat === "warning") && (
                            <div className="uf-step-comment" title={etape.commentaire}>
                                « {etape.commentaire} »
                            </div>
                        )}
                    </div>
                );
            })}
        </div>
    );
}
