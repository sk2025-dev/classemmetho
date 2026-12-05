import React from "react";
import { Link } from "@inertiajs/react";
import { CheckCircle, XCircle, AlertCircle, Award, Calendar, User, MapPin, Shield } from "lucide-react";

// Local component: DetailRow (used for non-verifiable case)
function DetailRow({ label, value, icon }) {
    return (
        <div className="flex items-center gap-3 text-sm">
            {icon && <span className="text-gray-400 w-5">{icon}</span>}
            <span className="text-gray-500 font-medium w-36 shrink-0">{label}</span>
            <span className="text-gray-900 font-semibold">{value || "—"}</span>
        </div>
    );
}

// Local component: DetailCard (used for verifiable case)
function DetailCard({ label, value, icon, color }) {
    return (
        <div className="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <div className="flex items-center gap-2 mb-2">
                {icon && <span style={{ color }}>{icon}</span>}
                <span className="text-xs font-bold text-gray-500 uppercase tracking-wider">{label}</span>
            </div>
            <span className="text-lg font-semibold text-gray-900">{value || "—"}</span>
        </div>
    );
}

// Local component: VerifiableIcon
function VerifiableIcon({ verifiable, size = 16 }) {
    return verifiable ? (
        <CheckCircle className="text-green-500" width={size} height={size} />
    ) : (
        <XCircle className="text-red-500" width={size} height={size} />
    );
}

// Local constant: STATUSES
const STATUSES = {
    VALIDEE: { bg: "bg-green-100 text-green-700 border-green-200", border: "#86efac", color: "#16a34a" },
    PUBLIEE: { bg: "bg-blue-100 text-blue-700 border-blue-200", border: "#93c5fd", color: "#1d4ed8" },
    ARCHIVEE: { bg: "bg-gray-100 text-gray-700 border-gray-200", border: "#d1d5db", color: "#374151" },
    CELEBRE: { bg: "bg-purple-100 text-purple-700 border-purple-200", border: "#c4b5fd", color: "#7c3aed" },
    TERMINE: { bg: "bg-emerald-100 text-emerald-700 border-emerald-200", border: "#6ee7b7", color: "#059669" },
    SOUMISE: { bg: "bg-yellow-100 text-yellow-700 border-yellow-200", border: "#fde047", color: "#ca8a04" },
    EN_ATTENTE: { bg: "bg-yellow-100 text-yellow-700 border-yellow-200", border: "#fde047", color: "#ca8a04" },
    REFUSEE: { bg: "bg-red-100 text-red-700 border-red-200", border: "#fca5a5", color: "#dc2626" },
    ANNULEE: { bg: "bg-gray-100 text-gray-700 border-gray-200", border: "#d1d5db", color: "#374151" },
};

const TYPE_COLORS = {
    bapteme: { bg: "#dbeafe", border: "#bfdbfe", text: "#1d4ed8", icon: "💧" },
    mariage: { bg: "#fce7f3", border: "#fbcfe8", text: "#be185d", icon: "💍" },
};

export default function CertificatVerification({ found, verifiable, reference, type_acte, type_label, statut, statut_label, membre, date_souhaitee, date_ceremonie, pasteur, conducteur, lieu_ceremonie, created_at, not_verifiable_reason }) {
    // Cas : référence introuvable
    if (!found) {
        return (
            <div className="min-h-screen flex items-center justify-center px-4"
                style={{ background: "linear-gradient(135deg, #6B46C1 0%, #1E40AF 50%, #B6C01A 100%)" }}>
                <div className="max-w-md w-full">
                    <div className="bg-white rounded-2xl shadow-xl overflow-hidden text-center p-8">
                        <div className="w-20 h-20 mx-auto mb-6 rounded-full bg-red-100 flex items-center justify-center">
                            <AlertCircle className="w-10 h-10 text-red-500" />
                        </div>
                        <h1 className="text-2xl font-bold text-gray-900 mb-2">
                            Certificat introuvable
                        </h1>
                        <p className="text-gray-600 mb-4">
                            Aucune demande ne correspond à la référence <strong className="font-mono">{reference}</strong>.
                        </p>
                        <p className="text-sm text-gray-500 mb-8">
                            Vérifiez la référence sur votre document et réessayez.
                        </p>
                        <Link
                            href="/"
                            className="inline-flex items-center gap-2 px-6 py-3 rounded-lg bg-blue-600 text-white font-semibold hover:bg-blue-700 transition-colors"
                        >
                            Retour à l'accueil
                        </Link>
                    </div>
                </div>
            </div>
        );
    }

    // Cas : trouvé mais pas vérifiable
    if (!verifiable) {
        const typeConfig = TYPE_COLORS[type_acte] || { bg: "#f3f4f6", border: "#d1d5db", text: "#374151", icon: "📋" };
        return (
            <div className="min-h-screen flex items-center justify-center px-4"
                style={{ background: "linear-gradient(135deg, #6B46C1 0%, #1E40AF 50%, #B6C01A 100%)" }}>
                <div className="max-w-2xl w-full">
                    <div className="bg-white rounded-2xl shadow-xl overflow-hidden">
                        {/* Header */}
                        <div className="p-6 border-b border-gray-100">
                            <div className="flex items-center justify-between mb-4">
                                <span className="inline-flex items-center gap-2 px-3 py-1 rounded-full text-sm font-bold"
                                    style={{ background: typeConfig.bg, color: typeConfig.text, border: `1px solid ${typeConfig.border}` }}>
                                    <span style={{ fontSize: 18 }}>{typeConfig.icon}</span>
                                    {type_label}
                                </span>
                                <span className="text-xs text-gray-500">Réf: {reference}</span>
                            </div>
                            <h1 className="text-2xl font-bold text-gray-900">{membre ? `${membre.prenom} ${membre.nom}` : "—"}</h1>
                            <p className="text-gray-500 mt-1">Référence : <span className="font-mono">{reference}</span></p>
                        </div>

                        {/* Status */}
                        <div className="p-6 border-b border-gray-100 bg-red-50 border-red-100 mx-4 mt-4 rounded-xl">
                            <div className="flex items-center gap-3">
                                <div className="w-10 h-10 rounded-full bg-red-100 flex items-center justify-center flex-shrink-0">
                                    <XCircle className="w-5 h-5 text-red-500" />
                                </div>
                                <div>
                                    <h3 className="text-lg font-bold text-red-700">Certificat non vérifiable</h3>
                                    <p className="text-red-600 mt-1">{not_verifiable_reason}</p>
                                </div>
                            </div>
                        </div>

                        {/* Détails */}
                        <div className="p-6 space-y-4">
                            <DetailRow label="Type d'acte" value={type_label} icon={Award} />
                            <DetailRow label="Statut" value={statut_label} icon={Shield} />
                            {date_souhaitee && <DetailRow label="Date souhaitée" value={date_souhaitee} icon={Calendar} />}
                            {pasteur && <DetailRow label="Pasteur" value={`${pasteur.prenom} ${pasteur.nom}`} icon={User} />}
                            {conducteur && <DetailRow label="Conducteur" value={`${conducteur.prenom} ${conducteur.nom}`} icon={User} />}
                            {lieu_ceremonie && <DetailRow label="Lieu" value={lieu_ceremonie} icon={MapPin} />}
                            <DetailRow label="Date de création" value={created_at} icon={Calendar} />
                        </div>

                        {/* Action */}
                        <div className="p-6 border-t border-gray-100">
                            <Link
                                href="/"
                                className="inline-flex items-center gap-2 w-full justify-center px-6 py-3 rounded-lg bg-blue-600 text-white font-semibold hover:bg-blue-700 transition-colors"
                            >
                                Retour à l'accueil
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        );
    }

    // Cas : vérifiable (succès)
    const typeConfig = TYPE_COLORS[type_acte] || { bg: "#dcfce7", border: "#86efac", text: "#166534", icon: "📜" };

    return (
        <div className="min-h-screen flex items-center justify-center px-4 py-12"
            style={{ background: "linear-gradient(135deg, #6B46C1 0%, #1E40AF 50%, #B6C01A 100%)" }}>
        <div className="max-w-2xl w-full">
            <div className="bg-white rounded-2xl shadow-xl overflow-hidden">
                {/* Header avec gradient */}
                <div className="p-6 border-b border-gray-100"
                    style={{ background: "linear-gradient(135deg, #6B46C1 0%, #1E40AF 50%, #B6C01A 100%)" }}>
                    <div className="flex items-center justify-between mb-4">
                        <span className="inline-flex items-center gap-2 px-3 py-1 rounded-full text-sm font-bold bg-white/20 text-white"
                            style={{ border: "1px solid rgba(255,255,255,0.3)" }}>
                            <span style={{ fontSize: 24 }}>{typeConfig.icon}</span>
                            {type_label}
                        </span>
                        <span className="text-sm font-mono text-white/80">Réf: {reference}</span>
                    </div>
                    <h1 className="text-3xl font-bold text-white mb-1">
                        {membre ? `${membre.prenom} ${membre.nom}` : "—"}
                    </h1>
                    <p className="text-white/80">Référence : <span className="font-mono">{reference}</span></p>
                </div>

                {/* Status vérifié */}
                <div className="p-6 border-b border-gray-100 bg-green-50 border-green-100 mx-4 mt-4 rounded-xl">
                    <div className="flex items-center gap-3">
                        <div className="w-12 h-12 rounded-full bg-green-100 flex items-center justify-center flex-shrink-0">
                            <CheckCircle className="w-6 h-6 text-green-500" />
                        </div>
                        <div>
                            <h3 className="text-xl font-bold text-green-700">✅ Certificat Authentique</h3>
                            <p className="text-green-600 mt-1">
                                Ce certificat a été validé par le pasteur et est officiellement enregistré dans les registres paroissiaux.
                            </p>
                        </div>
                    </div>
                </div>

                {/* Badge status */}
                <div className="p-6 border-b border-gray-100">
                    <div className="flex items-center gap-3">
                        <span className={`inline-flex items-center gap-2 px-4 py-2 rounded-full text-sm font-bold ${verifiable ? "bg-green-100 text-green-700 border-green-200" : "bg-red-100 text-red-700 border-red-200"}`}>
                            <VerifiableIcon verifiable={verifiable} size={16} />
                            <span>{verifiable ? "Certificat Vérifié" : "Non Vérifiable"}</span>
                        </span>
                        <span className={`inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-bold ${STATUSES[statut]?.bg || "bg-gray-100 text-gray-700 border-gray-200"}`}
                            style={{ border: `1px solid ${STATUSES[statut]?.border || "#d1d5db"}` }}>
                            {statut_label}
                        </span>
                    </div>
                </div>

                {/* Détails du certificat */}
                <div className="p-6 space-y-4">
                    <div className="grid gap-4 md:grid-cols-2">
                        <DetailCard label="Type d'acte" value={type_label} icon={Award} color={typeConfig.text} />
                        <DetailCard label="Statut" value={statut_label} icon={Shield} color={STATUSES[statut]?.color || "#16a34a"} />
                        {date_souhaitee && <DetailCard label="Date souhaitée" value={date_souhaitee} icon={Calendar} color="#374151" />}
                        {date_ceremonie && <DetailCard label="Date de cérémonie" value={date_ceremonie} icon={Calendar} color="#374151" />}
                        {pasteur && <DetailCard label="Pasteur célébrant" value={`${pasteur.prenom} ${pasteur.nom}`} icon={User} color="#374151" />}
                        {conducteur && <DetailCard label="Conducteur" value={`${conducteur.prenom} ${conducteur.nom}`} icon={User} color="#374151" />}
                        {lieu_ceremonie && <DetailCard label="Lieu de cérémonie" value={lieu_ceremonie} icon={MapPin} color="#374151" />}
                        <DetailCard label="Date d'enregistrement" value={created_at} icon={Calendar} color="#374151" />
                    </div>

                    {/* Sceau de validation */}
                    <div className="border-t border-gray-100 pt-6 text-center">
                        <div className="inline-flex flex-col items-center gap-2 p-4 rounded-xl"
                            style={{ background: "linear-gradient(135deg, #dcfce7 0%, #bbf7d0 100%)", border: "2px solid #86efac" }}>
                            <Shield className="w-8 h-8 text-green-600" />
                            <div className="text-sm font-semibold text-green-700">Registre paroissial officiel</div>
                            <div className="text-xs text-green-600">Certificat enregistré et authentifié</div>
                        </div>
                    </div>
                </div>

                {/* Actions */}
                <div className="p-6 border-t border-gray-100 space-y-3">
                    <Link
                        href="/"
                        className="inline-flex items-center gap-2 w-full justify-center px-6 py-3 rounded-lg bg-blue-600 text-white font-semibold hover:bg-blue-700 transition-colors"
                    >
                        Retour à l'accueil
                    </Link>
                    <p className="text-center text-xs text-gray-500">
                        QR Code généré le {new Date().toLocaleDateString("fr-FR")}
                    </p>
                </div>
            </div>
        </div>
    </div>
    );
}