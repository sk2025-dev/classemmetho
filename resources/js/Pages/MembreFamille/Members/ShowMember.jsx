import { Link } from "@inertiajs/react";
import {
    ArrowLeft,
    Award,
    Briefcase,
    Calendar,
    CheckCircle2,
    Church,
    Clock,
    Heart,
    Home,
    Mail,
    MapPin,
    Phone,
    User as UserIcon,
    Users,
} from "lucide-react";
import { withBasePath } from "../../../Utils/urlHelper";

// Formate une date en « jj/mm/aaaa » (fusion heure si présente) ; « — » sinon.
const formatDate = (value) => {
    if (!value) return "—";
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return "—";
    return date.toLocaleDateString("fr-FR", {
        day: "2-digit",
        month: "2-digit",
        year: "numeric",
        timeZone: "UTC",
    });
};

const formatDateTime = (value) => {
    if (!value) return "—";
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return "—";
    return date.toLocaleString("fr-FR", {
        day: "2-digit",
        month: "2-digit",
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit",
    });
};

const getGenreLabel = (genre) => (genre === "M" ? "Homme" : "Femme");

/**
 * Champ d'information en lecture seule.
 * N'affiche rien si la valeur est absente, pour ne pas remplir la fiche
 * de « — » parasites : seules les données réellement en base sont montrées.
 */
function InfoField({ label, value, icon: Icon, colorClass = "blue" }) {
    if (value === null || value === undefined || value === "") return null;
    const colors = {
        blue: "bg-blue-50 text-blue-600 border-blue-100",
        emerald: "bg-emerald-50 text-emerald-600 border-emerald-100",
        rose: "bg-rose-50 text-rose-600 border-rose-100",
        cyan: "bg-cyan-50 text-cyan-600 border-cyan-100",
        indigo: "bg-indigo-50 text-indigo-600 border-indigo-100",
    };
    return (
        <div className="flex items-start gap-3 bg-white rounded-xl p-4 border border-gray-100 shadow-sm">
            <div className={`p-2 rounded-lg border ${colors[colorClass] || colors.blue}`}>
                <Icon className="w-4 h-4" />
            </div>
            <div className="min-w-0">
                <p className="text-xs font-bold text-gray-400 uppercase tracking-wide">
                    {label}
                </p>
                <p className="text-sm font-semibold text-slate-800 break-words">
                    {value}
                </p>
            </div>
        </div>
    );
}

function SectionCard({ title, icon: Icon, colorClass, children }) {
    const colors = {
        blue: "from-blue-500 to-blue-600",
        emerald: "from-emerald-500 to-emerald-600",
        rose: "from-rose-500 to-rose-600",
        cyan: "from-cyan-500 to-cyan-600",
        indigo: "from-indigo-500 to-indigo-600",
    };
    return (
        <section className="bg-gray-50/60 rounded-2xl border border-gray-100 p-6 md:p-8">
            <h2 className="text-lg font-extrabold text-slate-900 flex items-center gap-3 mb-6">
                <span
                    className={`inline-flex items-center justify-center w-9 h-9 rounded-xl text-white bg-gradient-to-br ${colors[colorClass] || colors.blue}`}
                >
                    <Icon className="w-4 h-4" />
                </span>
                {title}
            </h2>
            {children}
        </section>
    );
}

/**
 * Fiche détaillée d'un membre de la famille — LECTURE SEULE.
 *
 * Miroir simplifié de ResponsableFamille/Members/ShowMember avec les droits
 * d'un membre_famille : consultation des membres de sa propre famille, sans
 * aucune action d'écriture (la modification de son propre profil reste sur
 * la page Inscriptions).
 */
export default function ShowMember({ member, family }) {
    const sacrements = member.sacrements;

    return (
        <div className="min-h-screen bg-gray-50">
            {/* Bandeau profil */}
            <div className="bg-gradient-to-br from-slate-900 via-slate-800 to-indigo-900 pb-28 pt-8 px-4 sm:px-8">
                <div className="max-w-5xl mx-auto">
                    <Link
                        href={withBasePath("", "/membre-famille/inscriptions")}
                        className="inline-flex items-center gap-2 text-white/80 hover:text-white hover:bg-white/10 px-4 py-2 rounded-full transition-all mb-6 text-sm font-medium backdrop-blur-sm"
                    >
                        <ArrowLeft className="w-4 h-4" />
                        Retour aux membres
                    </Link>
                    <div className="flex flex-col md:flex-row items-center gap-6">
                        <div className="w-28 h-28 rounded-2xl overflow-hidden bg-white/10 border-2 border-white/20 flex items-center justify-center shrink-0">
                            {member.profile_photo_url ? (
                                <img
                                    src={member.profile_photo_url}
                                    alt={`${member.prenom} ${member.nom}`}
                                    className="w-full h-full object-cover"
                                />
                            ) : (
                                <UserIcon className="w-12 h-12 text-white/40" />
                            )}
                        </div>
                        <div className="flex-1 text-center md:text-left space-y-3">
                            <h1 className="text-3xl md:text-4xl font-extrabold text-white tracking-tight">
                                {member.prenom}{" "}
                                <span className="text-white/50 font-light">
                                    {member.nom}
                                </span>
                            </h1>
                            {family?.nom && (
                                <p className="text-white/70 font-medium">
                                    Famille{" "}
                                    <span className="text-indigo-300">
                                        {family.nom}
                                    </span>
                                </p>
                            )}
                            <div className="flex flex-wrap justify-center md:justify-start gap-3">
                                <span className="px-4 py-1.5 rounded-full bg-white/10 text-white text-sm font-bold border border-white/20">
                                    {getGenreLabel(member.genre)}
                                </span>
                                {member.is_responsable && (
                                    <span className="px-4 py-1.5 rounded-full bg-amber-400/20 text-amber-200 text-sm font-bold border border-amber-300/30 flex items-center gap-1">
                                        <Award size={14} /> Responsable
                                    </span>
                                )}
                                {member.classe?.nom && (
                                    <span className="px-4 py-1.5 rounded-full bg-blue-400/20 text-blue-100 text-sm font-bold border border-blue-300/30">
                                        {member.classe.nom}
                                    </span>
                                )}
                                {member.role_label && (
                                    <span className="px-4 py-1.5 rounded-full bg-emerald-400/20 text-emerald-100 text-sm font-bold border border-emerald-300/30">
                                        {member.role_label}
                                    </span>
                                )}
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {/* Contenu */}
            <div className="max-w-5xl mx-auto px-4 sm:px-8 -mt-20 pb-16 space-y-8">
                {/* Informations personnelles */}
                <SectionCard
                    title="Informations Personnelles"
                    icon={UserIcon}
                    colorClass="blue"
                >
                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        <InfoField
                            label="Prénom"
                            value={member.prenom}
                            icon={UserIcon}
                        />
                        <InfoField
                            label="Nom"
                            value={member.nom}
                            icon={UserIcon}
                        />
                        <InfoField
                            label="Genre"
                            value={getGenreLabel(member.genre)}
                            icon={Heart}
                        />
                        <InfoField
                            label="Email"
                            value={member.email}
                            icon={Mail}
                        />
                        <InfoField
                            label="Téléphone"
                            value={member.telephone}
                            icon={Phone}
                        />
                        <InfoField
                            label="Téléphone Secours"
                            value={member.telephone2}
                            icon={Phone}
                        />
                        <InfoField
                            label="Date de Naissance"
                            value={formatDate(member.date_naissance)}
                            icon={Calendar}
                        />
                        <InfoField
                            label="Lieu de Naissance"
                            value={member.lieu_naissance}
                            icon={MapPin}
                        />
                        <InfoField
                            label="N° CNI"
                            value={member.numero_cni}
                            icon={UserIcon}
                        />
                    </div>
                </SectionCard>

                {/* Informations professionnelles */}
                <SectionCard
                    title="Informations Professionnelles"
                    icon={Briefcase}
                    colorClass="emerald"
                >
                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        <InfoField
                            label="Profession"
                            value={member.profession}
                            icon={Briefcase}
                            colorClass="emerald"
                        />
                        <InfoField
                            label="Niveau d'étude"
                            value={member.niveau_etude}
                            icon={Briefcase}
                            colorClass="emerald"
                        />
                        <InfoField
                            label="Fonction Église"
                            value={
                                member.fonctions?.length > 0
                                    ? member.fonctions
                                          .map((f) => f.nom)
                                          .join(", ")
                                    : member.fonction?.nom || null
                            }
                            icon={Award}
                            colorClass="emerald"
                        />
                        {member.ville?.nom && (
                            <InfoField
                                label="Ville"
                                value={member.ville.nom}
                                icon={Home}
                                colorClass="emerald"
                            />
                        )}
                    </div>
                </SectionCard>

                {/* Statut marital */}
                <SectionCard
                    title="Statut Marital"
                    icon={Heart}
                    colorClass="rose"
                >
                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        <InfoField
                            label="Statut"
                            value={member.statut_marital || "Non spécifié"}
                            icon={Heart}
                            colorClass="rose"
                        />
                        {member.statut_marital &&
                            member.statut_marital !== "Célibataire" && (
                                <>
                                    {member.date_mariage && (
                                        <InfoField
                                            label="Date du mariage civil"
                                            value={formatDate(
                                                member.date_mariage,
                                            )}
                                            icon={Calendar}
                                            colorClass="rose"
                                        />
                                    )}
                                    {member.lieu_mariage && (
                                        <InfoField
                                            label="Lieu du mariage civil"
                                            value={member.lieu_mariage}
                                            icon={MapPin}
                                            colorClass="rose"
                                        />
                                    )}
                                </>
                            )}
                    </div>
                </SectionCard>

                {/* Sacrements */}
                {sacrements && (
                    <SectionCard
                        title="Vie Spirituelle & Sacrements"
                        icon={Church}
                        colorClass="indigo"
                    >
                        <div className="flex flex-wrap gap-3 mb-6">
                            {sacrements.baptise && (
                                <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-indigo-100 text-indigo-700 text-xs font-bold border border-indigo-200">
                                    <CheckCircle2 size={13} /> Baptisé(e)
                                </span>
                            )}
                            {sacrements.premiere_communion && (
                                <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-indigo-100 text-indigo-700 text-xs font-bold border border-indigo-200">
                                    <CheckCircle2 size={13} /> 1ère Communion
                                </span>
                            )}
                            {sacrements.marie_religieusement && (
                                <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-indigo-100 text-indigo-700 text-xs font-bold border border-indigo-200">
                                    <CheckCircle2 size={13} /> Mariage
                                    Religieux
                                </span>
                            )}
                            {sacrements.est_marie && (
                                <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-rose-100 text-rose-700 text-xs font-bold border border-rose-200">
                                    <CheckCircle2 size={13} /> Marié(e) Civil
                                </span>
                            )}
                            {sacrements.dot_effectue && (
                                <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-rose-100 text-rose-700 text-xs font-bold border border-rose-200">
                                    <CheckCircle2 size={13} /> Doté(e)
                                </span>
                            )}
                        </div>
                        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                            {sacrements.bapteme_date && (
                                <InfoField
                                    label="Date du baptême"
                                    value={formatDate(sacrements.bapteme_date)}
                                    icon={Calendar}
                                    colorClass="indigo"
                                />
                            )}
                            {sacrements.bapteme_lieu && (
                                <InfoField
                                    label="Lieu du baptême"
                                    value={sacrements.bapteme_lieu}
                                    icon={MapPin}
                                    colorClass="indigo"
                                />
                            )}
                            {sacrements.premiere_communion_date && (
                                <InfoField
                                    label="Date 1ère Communion"
                                    value={formatDate(
                                        sacrements.premiere_communion_date,
                                    )}
                                    icon={Calendar}
                                    colorClass="indigo"
                                />
                            )}
                            {sacrements.premiere_communion_lieu && (
                                <InfoField
                                    label="Lieu 1ère Communion"
                                    value={sacrements.premiere_communion_lieu}
                                    icon={MapPin}
                                    colorClass="indigo"
                                />
                            )}
                            {sacrements.mariage_religieux_date && (
                                <InfoField
                                    label="Date mariage religieux"
                                    value={formatDate(
                                        sacrements.mariage_religieux_date,
                                    )}
                                    icon={Calendar}
                                    colorClass="indigo"
                                />
                            )}
                            {sacrements.mariage_religieux_lieu && (
                                <InfoField
                                    label="Lieu mariage religieux"
                                    value={sacrements.mariage_religieux_lieu}
                                    icon={MapPin}
                                    colorClass="indigo"
                                />
                            )}
                        </div>
                    </SectionCard>
                )}

                {/* Informations familiales */}
                <SectionCard
                    title="Informations Familiales"
                    icon={Users}
                    colorClass="cyan"
                >
                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        <InfoField
                            label="Relation"
                            value={member.relation}
                            icon={Users}
                            colorClass="cyan"
                        />
                        {member.tribu?.nom && (
                            <InfoField
                                label="Tribu"
                                value={member.tribu.nom}
                                icon={Users}
                                colorClass="cyan"
                            />
                        )}
                        {member.classe?.nom && (
                            <InfoField
                                label="Classe Méthodiste"
                                value={member.classe.nom}
                                icon={Award}
                                colorClass="cyan"
                            />
                        )}
                        <InfoField
                            label="Statut du compte"
                            value={member.status_label}
                            icon={Award}
                            colorClass="cyan"
                        />
                        <InfoField
                            label="Rôle"
                            value={member.role_label}
                            icon={Award}
                            colorClass="cyan"
                        />
                    </div>
                </SectionCard>

                {/* Historique */}
                <SectionCard
                    title="Historique d'Enregistrement"
                    icon={Clock}
                    colorClass="blue"
                >
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <InfoField
                            label="Création"
                            value={formatDateTime(member.created_at)}
                            icon={Calendar}
                        />
                        <InfoField
                            label="Modification"
                            value={formatDateTime(member.updated_at)}
                            icon={Clock}
                        />
                    </div>
                </SectionCard>
            </div>
        </div>
    );
}