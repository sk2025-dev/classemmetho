import { useMemo, useState, useCallback } from "react";
import { router, usePage } from "@inertiajs/react";
import ConfirmationModal from "../../../Components/ConfirmationModal";
import { withBasePath } from "../../../Utils/urlHelper";

function formatDate(iso) {
    if (!iso) return "—";
    const d = String(iso).slice(0, 10);
    const [y, m, day] = d.split("-");
    if (!y || !m || !day) return d;
    return `${day}/${m}/${y}`;
}

function formatDateForInput(iso) {
    if (!iso) return "";
    return String(iso).slice(0, 10);
}

function getTodayISO() {
    return new Date().toISOString().slice(0, 10);
}

function getCurrentYear() {
    return new Date().getFullYear();
}

/**
 * Valide un formulaire côté client.
 * Retourne un objet { isValid: boolean, errors: object }
 */
function validateOpenForm(form) {
    const errors = {};
    const today = getTodayISO();

    // Année
    if (!form.annee || String(form.annee).trim() === "") {
        errors.annee = "L'année est obligatoire.";
    } else {
        const annee = parseInt(form.annee, 10);
        if (isNaN(annee) || annee < 2000 || annee > 2100) {
            errors.annee = "L'année doit être entre 2000 et 2100.";
        }
    }

    // Titre : au moins une lettre
    if (!form.titre || String(form.titre).trim() === "") {
        errors.titre = "Le titre est obligatoire.";
    } else if (!/[\p{L}]/u.test(form.titre)) {
        errors.titre = "Le titre doit contenir au moins une lettre.";
    }

    // Date d'ouverture
    if (!form.date_ouverture) {
        errors.date_ouverture = "La date d'ouverture est obligatoire.";
    } else if (form.date_ouverture < today) {
        errors.date_ouverture = "La date d'ouverture ne peut pas être dans le passé.";
    }

    // Date de fermeture
    if (!form.date_fermeture) {
        errors.date_fermeture = "La date de fermeture est obligatoire.";
    } else if (form.date_fermeture < today) {
        errors.date_fermeture = "La date de fermeture ne peut pas être dans le passé.";
    }

    // Cohérence date_ouverture <= date_fermeture
    if (form.date_ouverture && form.date_fermeture && form.date_ouverture > form.date_fermeture) {
        errors.date_fermeture = "La date de fermeture doit être postérieure ou égale à la date d'ouverture.";
    }

    // Cohérence année / date_ouverture
    if (form.annee && form.date_ouverture) {
        const anneeOuverture = form.date_ouverture.slice(0, 4);
        if (String(form.annee) !== anneeOuverture) {
            errors.annee = `L'année doit correspondre à l'année de la date d'ouverture (${anneeOuverture}).`;
        }
    }

    return { isValid: Object.keys(errors).length === 0, errors };
}

/**
 * Valide le formulaire de réouverture.
 * Pour la réouverture, les dates peuvent être dans le passé (réouverture rétroactive).
 */
function validateReopenForm(form) {
    const errors = {};

    // Année (ne doit pas changer par rapport à la campagne)
    if (!form.annee || String(form.annee).trim() === "") {
        errors.annee = "L'année est obligatoire.";
    }

    // Titre : au moins une lettre
    if (!form.titre || String(form.titre).trim() === "") {
        errors.titre = "Le titre est obligatoire.";
    } else if (!/[\p{L}]/u.test(form.titre)) {
        errors.titre = "Le titre doit contenir au moins une lettre.";
    }

    // Date d'ouverture (pas de restriction "pas dans le passé" pour réouverture)
    if (!form.date_ouverture) {
        errors.date_ouverture = "La date d'ouverture est obligatoire.";
    }

    // Date de fermeture
    if (!form.date_fermeture) {
        errors.date_fermeture = "La date de fermeture est obligatoire.";
    }

    // Cohérence date_ouverture <= date_fermeture
    if (form.date_ouverture && form.date_fermeture && form.date_ouverture > form.date_fermeture) {
        errors.date_fermeture = "La date de fermeture doit être postérieure ou égale à la date d'ouverture.";
    }

    // Motif réouverture : obligatoire, au moins une lettre
    if (!form.motif_reouverture || String(form.motif_reouverture).trim() === "") {
        errors.motif_reouverture = "Le motif de réouverture est obligatoire.";
    } else if (!/[\p{L}]/u.test(form.motif_reouverture)) {
        errors.motif_reouverture = "Le motif doit contenir au moins une lettre.";
    }

    return { isValid: Object.keys(errors).length === 0, errors };
}

export default function TabInscriptionBapteme({
    campagnes = [],
    status = {},
    toast = { success: () => {}, error: () => {}, warning: () => {}, info: () => {} },
}) {
    const { flash, errors: inertiaErrors } = usePage().props;
    const open = !!status?.inscriptions_ouvertes;
    const active = status?.campagne;
    const today = getTodayISO();
    const year = getCurrentYear();

    // États formulaires
    const [openForm, setOpenForm] = useState({
        annee: year,
        titre: `Inscription baptême / 1ère communion ${year}`,
        date_ouverture: today,
        date_fermeture: `${year}-12-31`,
    });
    const [openFormErrors, setOpenFormErrors] = useState({});

    const [reopenForm, setReopenForm] = useState({
        campagneId: null,
        annee: year,
        titre: "",
        date_ouverture: today,
        date_fermeture: `${year}-12-31`,
        motif_reouverture: "",
    });
    const [reopenFormErrors, setReopenFormErrors] = useState({});

    const [processing, setProcessing] = useState(false);
    const [closingCampaign, setClosingCampaign] = useState(null);
    const [archivingCampaign, setArchivingCampaign] = useState(null);

    const sorted = useMemo(
        () => [...campagnes].sort((a, b) => (b.id || 0) - (a.id || 0)),
        [campagnes],
    );

    // Handlers pour formulaire ouverture
    const handleOpenChange = useCallback((field, value) => {
        setOpenForm((prev) => ({ ...prev, [field]: value }));
        // Effacer l'erreur du champ quand l'utilisateur modifie
        if (openFormErrors[field]) {
            setOpenFormErrors((prev) => ({ ...prev, [field]: undefined }));
        }
    }, [openFormErrors]);

    const handleReopenChange = useCallback((field, value) => {
        setReopenForm((prev) => ({ ...prev, [field]: value }));
        if (reopenFormErrors[field]) {
            setReopenFormErrors((prev) => ({ ...prev, [field]: undefined }));
        }
    }, [reopenFormErrors]);

    const submitOpen = useCallback((e) => {
        e.preventDefault();
        const { isValid, errors } = validateOpenForm(openForm);
        setOpenFormErrors(errors);
        if (!isValid) return;

        // Vérification supplémentaire : pas de campagne déjà ouverte
        if (open) {
            toast.error("Une campagne est déjà ouverte. Fermez-la avant d'en créer une nouvelle.");
            return;
        }

        setProcessing(true);
        router.post(
            withBasePath("", "/admin/liturgie/campagne-sacrements"),
            openForm,
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    const error = page.props.flash?.error;
                    if (error) {
                        toast.error(error);
                    } else {
                        toast.success(page.props.flash?.success || "Inscriptions ouvertes avec succès.");
                        // Recharger la page pour mettre à jour le statut de la campagne
                        router.reload({ only: ["campagnesSacrements", "campagneSacrementStatus"] });
                    }
                },
                onFinish: () => setProcessing(false),
                onError: (validationErrors) => {
                    // Convertir les erreurs Inertia en format local
                    const fieldErrors = {};
                    Object.keys(validationErrors).forEach((key) => {
                        fieldErrors[key] = Array.isArray(validationErrors[key])
                            ? validationErrors[key][0]
                            : validationErrors[key];
                    });
                    setOpenFormErrors(fieldErrors);
                },
            },
        );
    }, [openForm, open, toast]);

    const fermer = useCallback((id) => {
        if (processing) return;
        setClosingCampaign(campagnes.find((c) => c.id === id) || { id });
    }, [campagnes, processing]);

    const confirmClosure = useCallback(() => {
        if (processing || !closingCampaign) return;
        const id = closingCampaign.id;
        setProcessing(true);
        router.post(
            withBasePath("", `/admin/liturgie/campagne-sacrements/${id}/fermer`),
            {},
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    setClosingCampaign(null);
                    const error = page.props.flash?.error;
                    if (error) {
                        toast.error(error);
                    } else {
                        toast.success(page.props.flash?.success || "Les inscriptions ont été fermées avec succès.");
                        // Recharger la page pour mettre à jour le statut de la campagne
                        router.reload({ only: ["campagnesSacrements", "campagneSacrementStatus"] });
                    }
                },
                onError: (validationErrors) => {
                    setClosingCampaign(null);
                    const msg = Object.values(validationErrors).flat().join(" ") || "Impossible de fermer les inscriptions.";
                    toast.error(msg);
                },
                onFinish: () => setProcessing(false),
            },
        );
    }, [closingCampaign, processing, toast]);

    const startReopen = useCallback((c) => {
        setReopenForm({
            campagneId: c.id,
            annee: c.annee || year, // Année figée = année de la campagne
            titre: c.titre || `Inscription baptême / 1ère communion ${c.annee || year}`,
            date_ouverture: formatDateForInput(c.date_ouverture) || today,
            date_fermeture: formatDateForInput(c.date_fermeture) || `${year}-12-31`,
            motif_reouverture: "",
        });
        setReopenFormErrors({});
    }, [year, today]);

    const submitReopen = useCallback((e) => {
        e.preventDefault();
        if (!reopenForm.campagneId) return;

        const { isValid, errors } = validateReopenForm(reopenForm);
        setReopenFormErrors(errors);
        if (!isValid) return;

        setProcessing(true);
        router.post(
            withBasePath("", `/admin/liturgie/campagne-sacrements/${reopenForm.campagneId}/reouvrir`),
            {
                annee: reopenForm.annee,
                titre: reopenForm.titre,
                date_ouverture: reopenForm.date_ouverture,
                date_fermeture: reopenForm.date_fermeture,
                motif_reouverture: reopenForm.motif_reouverture,
            },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    const error = page.props.flash?.error;
                    if (error) {
                        toast.error(error);
                    } else {
                        toast.success(page.props.flash?.success || "Inscriptions réouvertes avec succès.");
                        // Recharger la page pour mettre à jour le statut de la campagne
                        router.reload({ only: ["campagnesSacrements", "campagneSacrementStatus"] });
                    }
                },
                onFinish: () => {
                    setProcessing(false);
                    setReopenForm((prev) => ({ ...prev, campagneId: null }));
                },
                onError: (validationErrors) => {
                    const fieldErrors = {};
                    Object.keys(validationErrors).forEach((key) => {
                        fieldErrors[key] = Array.isArray(validationErrors[key])
                            ? validationErrors[key][0]
                            : validationErrors[key];
                    });
                    setReopenFormErrors(fieldErrors);
                },
            },
        );
    }, [reopenForm, toast]);

    const archiver = useCallback((id) => {
        if (processing) return;
        setArchivingCampaign(campagnes.find((c) => c.id === id) || { id });
    }, [campagnes, processing]);

    const confirmArchive = useCallback(() => {
        if (processing || !archivingCampaign) return;
        const id = archivingCampaign.id;
        setProcessing(true);
        router.post(
            withBasePath("", `/admin/liturgie/campagne-sacrements/${id}/archiver`),
            {},
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    setArchivingCampaign(null);
                    const error = page.props.flash?.error;
                    if (error) {
                        toast.error(error);
                    } else {
                        toast.success(page.props.flash?.success || "Campagne archivée avec succès.");
                        // Recharger la page pour mettre à jour le statut de la campagne
                        router.reload({ only: ["campagnesSacrements", "campagneSacrementStatus"] });
                    }
                },
                onError: (validationErrors) => {
                    setArchivingCampaign(null);
                    const msg = Object.values(validationErrors).flat().join(" ") || "Impossible d'archiver la campagne.";
                    toast.error(msg);
                },
                onFinish: () => setProcessing(false),
            },
        );
    }, [archivingCampaign, processing, toast]);

    // Fusionner les erreurs Inertia (flash) avec les erreurs locales
    const mergedOpenErrors = { ...openFormErrors, ...inertiaErrors };
    const mergedReopenErrors = { ...reopenFormErrors, ...inertiaErrors };

    return (
        <div className="space-y-6 max-w-5xl mx-auto">
            {/* Modale de confirmation fermeture */}
            <ConfirmationModal
                isOpen={!!closingCampaign}
                type="custom"
                title="Fermer les inscriptions ?"
                itemName={closingCampaign?.titre || "Baptême et première communion"}
                message="La fermeture bloque les nouvelles inscriptions et permet aux conducteurs de transmettre leurs listes après vérification. Les dossiers déjà enregistrés sont conservés."
                confirmText="Fermer les inscriptions"
                cancelText="Garder les inscriptions ouvertes"
                loading={processing}
                onConfirm={confirmClosure}
                onCancel={() => { if (!processing) setClosingCampaign(null); }}
            />

            {/* Modale de confirmation archivage */}
            <ConfirmationModal
                isOpen={!!archivingCampaign}
                type="danger"
                title="Archiver la campagne ?"
                itemName={archivingCampaign?.titre || "Cette campagne"}
                message="L'archivage est définitif : la campagne ne pourra plus être réouverte ni modifiée. Tous les dossiers doivent être archivés au préalable."
                confirmText="Archiver définitivement"
                cancelText="Annuler"
                loading={processing}
                onConfirm={confirmArchive}
                onCancel={() => { if (!processing) setArchivingCampaign(null); }}
            />

            {/* Lien vers l'espace sacrements */}
            <a
                href={withBasePath("", "/sacrements")}
                className="inline-block rounded-lg bg-emerald-800 px-4 py-3 font-medium text-white"
            >
                Ouvrir les inscriptions, les listes et les archives
            </a>

            {/* Flash messages (success/error globaux) */}
            {(flash?.success || flash?.error) && (
                <div
                    className={`rounded-xl border px-4 py-3 text-sm font-medium ${
                        flash.success
                            ? "bg-green-50 border-green-200 text-green-800"
                            : "bg-red-50 border-red-200 text-red-800"
                    }`}
                >
                    {flash.success || flash.error}
                </div>
            )}

            {/* État actuel */}
            <div
                className={`rounded-2xl border p-5 ${
                    open
                        ? "bg-emerald-50 border-emerald-200"
                        : "bg-amber-50 border-amber-200"
                }`}
            >
                <p className="text-xs font-bold uppercase tracking-wider text-slate-500 mb-1">
                    État actuel
                </p>
                <p className="text-lg font-bold text-slate-900">
                    {open ? "Inscriptions ouvertes" : "Inscriptions fermées"}
                </p>
                {active && (
                    <p className="text-sm text-slate-600 mt-1">
                        {active.titre || `Année ${active.annee}`} ·{" "}
                        {formatDate(active.date_ouverture)} →{" "}
                        {formatDate(active.date_fermeture)}
                    </p>
                )}
                {!open && status?.message_fermee && (
                    <p className="text-sm text-amber-800 mt-2">
                        {status.message_fermee}
                    </p>
                )}
            </div>

            {/* Formulaire OUVRIR (seulement si aucune campagne ouverte) */}
            {!open && (
                <form
                    onSubmit={submitOpen}
                    className="bg-white rounded-2xl border border-slate-200 p-6 space-y-4 shadow-sm"
                    noValidate
                >
                    <h2 className="text-lg font-bold text-slate-900">
                        Ouvrir les inscriptions baptême
                    </h2>
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <Field label="Année" error={mergedOpenErrors.annee}>
                            <input
                                type="number"
                                value={openForm.annee}
                                onChange={(e) => handleOpenChange("annee", e.target.value)}
                                className={`w-full border rounded-lg px-3 py-2 text-sm ${
                                    mergedOpenErrors.annee ? "border-red-400 focus:border-red-500 focus:ring-red-200" : "border-slate-300"
                                }`}
                                min="2000"
                                max="2100"
                                disabled={processing}
                            />
                        </Field>
                        <Field label="Titre" error={mergedOpenErrors.titre}>
                            <input
                                value={openForm.titre}
                                onChange={(e) => handleOpenChange("titre", e.target.value)}
                                className={`w-full border rounded-lg px-3 py-2 text-sm ${
                                    mergedOpenErrors.titre ? "border-red-400 focus:border-red-500 focus:ring-red-200" : "border-slate-300"
                                }`}
                                maxLength={255}
                                disabled={processing}
                            />
                        </Field>
                        <Field label="Date d'ouverture" error={mergedOpenErrors.date_ouverture}>
                            <input
                                type="date"
                                min={today}
                                required
                                value={openForm.date_ouverture}
                                onChange={(e) => handleOpenChange("date_ouverture", e.target.value)}
                                className={`w-full border rounded-lg px-3 py-2 text-sm ${
                                    mergedOpenErrors.date_ouverture ? "border-red-400 focus:border-red-500 focus:ring-red-200" : "border-slate-300"
                                }`}
                                disabled={processing}
                            />
                        </Field>
                        <Field label="Date de fermeture" error={mergedOpenErrors.date_fermeture}>
                            <input
                                type="date"
                                min={today}
                                required
                                value={openForm.date_fermeture}
                                onChange={(e) => handleOpenChange("date_fermeture", e.target.value)}
                                className={`w-full border rounded-lg px-3 py-2 text-sm ${
                                    mergedOpenErrors.date_fermeture ? "border-red-400 focus:border-red-500 focus:ring-red-200" : "border-slate-300"
                                }`}
                                disabled={processing}
                            />
                        </Field>
                    </div>
                    <button
                        type="submit"
                        disabled={processing}
                        className="inline-flex items-center px-4 py-2.5 rounded-lg bg-emerald-600 text-white text-sm font-bold hover:bg-emerald-700 disabled:opacity-60 disabled:cursor-not-allowed"
                    >
                        {processing ? "Ouverture…" : "Ouvrir les inscriptions"}
                    </button>
                </form>
            )}

            {/* Campagne active : bouton Fermer + Archiver */}
            {open && active?.id && (
                <div className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm flex flex-col sm:flex-row gap-3 sm:items-center sm:justify-between">
                    <div>
                        <h2 className="text-lg font-bold text-slate-900">
                            Inscriptions actives
                        </h2>
                        <p className="text-sm text-slate-600">
                            Fermer pour bloquer toute nouvelle inscription.
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <button
                            type="button"
                            disabled={processing}
                            onClick={() => fermer(active.id)}
                            className="inline-flex items-center px-4 py-2.5 rounded-lg bg-red-600 text-white text-sm font-bold hover:bg-red-700 disabled:opacity-60 disabled:cursor-not-allowed"
                        >
                            Fermer
                        </button>
                        {!active.est_ouverte && !active.archivee_at && (
                            <button
                                type="button"
                                disabled={processing}
                                onClick={() => archiver(active.id)}
                                className="inline-flex items-center px-4 py-2.5 rounded-lg bg-slate-600 text-white text-sm font-bold hover:bg-slate-700 disabled:opacity-60 disabled:cursor-not-allowed"
                            >
                                Archiver
                            </button>
                        )}
                    </div>
                </div>
            )}

            {/* Formulaire RÉOUVRIR */}
            {reopenForm.campagneId && (
                <form
                    onSubmit={submitReopen}
                    className="bg-white rounded-2xl border border-blue-200 p-6 space-y-4 shadow-sm"
                    noValidate
                >
                    <h2 className="text-lg font-bold text-slate-900">
                        Réouvrir les inscriptions
                    </h2>
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <Field label="Année (figée)" error={mergedReopenErrors.annee}>
                            <input
                                type="number"
                                value={reopenForm.annee}
                                onChange={(e) => handleReopenChange("annee", e.target.value)}
                                className="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm bg-slate-50 cursor-not-allowed"
                                readOnly
                            />
                            <p className="text-xs text-slate-500">L'année ne peut pas être modifiée.</p>
                        </Field>
                        <Field label="Titre" error={mergedReopenErrors.titre}>
                            <input
                                value={reopenForm.titre}
                                onChange={(e) => handleReopenChange("titre", e.target.value)}
                                className={`w-full border rounded-lg px-3 py-2 text-sm ${
                                    mergedReopenErrors.titre ? "border-red-400 focus:border-red-500 focus:ring-red-200" : "border-slate-300"
                                }`}
                                maxLength={255}
                                disabled={processing}
                            />
                        </Field>
                        <Field label="Date d'ouverture" error={mergedReopenErrors.date_ouverture}>
                            <input
                                type="date"
                                required
                                value={reopenForm.date_ouverture}
                                onChange={(e) => handleReopenChange("date_ouverture", e.target.value)}
                                className={`w-full border rounded-lg px-3 py-2 text-sm ${
                                    mergedReopenErrors.date_ouverture ? "border-red-400 focus:border-red-500 focus:ring-red-200" : "border-slate-300"
                                }`}
                                disabled={processing}
                            />
                        </Field>
                        <Field label="Date de fermeture" error={mergedReopenErrors.date_fermeture}>
                            <input
                                type="date"
                                required
                                value={reopenForm.date_fermeture}
                                onChange={(e) => handleReopenChange("date_fermeture", e.target.value)}
                                className={`w-full border rounded-lg px-3 py-2 text-sm ${
                                    mergedReopenErrors.date_fermeture ? "border-red-400 focus:border-red-500 focus:ring-red-200" : "border-slate-300"
                                }`}
                                disabled={processing}
                            />
                        </Field>
                        <Field label="Motif de réouverture" error={mergedReopenErrors.motif_reouverture}>
                            <input
                                value={reopenForm.motif_reouverture}
                                onChange={(e) => handleReopenChange("motif_reouverture", e.target.value)}
                                className={`w-full border rounded-lg px-3 py-2 text-sm ${
                                    mergedReopenErrors.motif_reouverture ? "border-red-400 focus:border-red-500 focus:ring-red-200" : "border-slate-300"
                                }`}
                                maxLength={500}
                                placeholder="Ex. prolongation pastorale, dates ajustées..."
                                disabled={processing}
                            />
                            <p className="text-xs text-slate-500">Obligatoire : doit contenir au moins une lettre.</p>
                        </Field>
                    </div>
                    <div className="flex gap-2">
                        <button
                            type="submit"
                            disabled={processing}
                            className="inline-flex items-center px-4 py-2.5 rounded-lg bg-blue-600 text-white text-sm font-bold hover:bg-blue-700 disabled:opacity-60 disabled:cursor-not-allowed"
                        >
                            Confirmer la réouverture
                        </button>
                        <button
                            type="button"
                            onClick={() =>
                                setReopenForm((p) => ({ ...p, campagneId: null }))
                            }
                            disabled={processing}
                            className="inline-flex items-center px-4 py-2.5 rounded-lg border border-slate-300 text-slate-700 text-sm font-bold hover:bg-slate-50 disabled:opacity-60"
                        >
                            Annuler
                        </button>
                    </div>
                </form>
            )}

            {/* Historique */}
            <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
                <div className="px-5 py-4 border-b border-slate-100">
                    <h2 className="text-lg font-bold text-slate-900">
                        Historique
                    </h2>
                </div>
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="bg-slate-50 text-left text-slate-500">
                            <tr>
                                <th className="px-4 py-3 font-semibold">Année</th>
                                <th className="px-4 py-3 font-semibold">Période</th>
                                <th className="px-4 py-3 font-semibold">Statut</th>
                                <th className="px-4 py-3 font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {sorted.length === 0 && (
                                <tr>
                                    <td colSpan={4} className="px-4 py-8 text-center text-slate-500">
                                        Aucune ouverture pour le moment.
                                    </td>
                                </tr>
                            )}
                            {sorted.map((c) => (
                                <tr key={c.id} className="border-t border-slate-100">
                                    <td className="px-4 py-3">
                                        <div className="font-semibold text-slate-900">
                                            {c.annee}
                                        </div>
                                        <div className="text-xs text-slate-500">
                                            {c.titre}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 text-slate-700">
                                        {formatDate(c.date_ouverture)} →{" "}
                                        {formatDate(c.date_fermeture)}
                                    </td>
                                    <td className="px-4 py-3">
                                        <span
                                            className={`inline-flex px-2.5 py-1 rounded-full text-xs font-bold ${
                                                c.est_ouverte
                                                    ? "bg-emerald-100 text-emerald-800"
                                                    : c.archivee_at
                                                    ? "bg-slate-100 text-slate-700"
                                                    : "bg-amber-100 text-amber-800"
                                            }`}
                                        >
                                            {c.archivee_at
                                                ? "Archivée"
                                                : c.est_ouverte
                                                ? "Ouverte"
                                                : "Fermée"}
                                        </span>
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex gap-2 flex-wrap">
                                            {!c.est_ouverte && !c.archivee_at && (
                                                <button
                                                    type="button"
                                                    onClick={() => startReopen(c)}
                                                    className="text-sm font-semibold text-blue-700 hover:underline"
                                                >
                                                    Réouvrir
                                                </button>
                                            )}
                                            {c.est_ouverte && (
                                                <button
                                                    type="button"
                                                    onClick={() => fermer(c.id)}
                                                    className="text-sm font-semibold text-red-700 hover:underline"
                                                >
                                                    Fermer
                                                </button>
                                            )}
                                            {!c.est_ouverte && !c.archivee_at && (
                                                <button
                                                    type="button"
                                                    onClick={() => archiver(c.id)}
                                                    className="text-sm font-semibold text-slate-700 hover:underline"
                                                >
                                                    Archiver
                                                </button>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
}

function Field({ label, children, error }) {
    return (
        <label className="block space-y-1.5">
            <span className="text-xs font-bold uppercase tracking-wider text-slate-500">
                {label}
            </span>
            {children}
            {error && (
                <p className="text-xs text-red-600" role="alert">
                    {error}
                </p>
            )}
        </label>
    );
}