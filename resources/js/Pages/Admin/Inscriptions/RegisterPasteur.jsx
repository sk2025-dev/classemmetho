import React, { useState, useEffect, useRef, useMemo } from "react";
import axios from "axios";
import { Link, usePage } from "@inertiajs/react";
import AddressAutocomplete from "../../../Components/AddressAutocomplete";
import Select2Single from "../../../Components/Select2Single";
import Select2Fonction from "../../../Components/Select2Fonction";
import { useToastWithErrorHandling } from "../../../Hooks/useToastWithErrorHandling";
import ToastContainer from "../../../Components/ToastContainer";
import { useDebounce } from "../../../Hooks/useDebounce";
import { sanitizeUppercasePrenom } from "../../../Helpers/nameSanitizers";
import FormField from "@/Components/FormField";
import { withBasePath } from "../../../Utils/urlHelper";
import {
    GENDER_OPTIONS,
    EMPLOYMENT_STATUS_OPTIONS,
    MARITAL_STATUS_OPTIONS,
    RESPONSABLE_MARITAL_STATUS_OPTIONS,
    RELATION_OPTIONS,
    buildClasseOptions,
    buildVilleOptions,
    getRelationsByGender,
} from "../../../Helpers/select2SingleOptions";
import {
    usePersistentState,
    clearFormPersistedData,
} from "../../../Hooks/usePersistentState";
import {
    Home,
    User,
    BookOpen,
    Users,
    CheckCircle,
    MapPin,
    Phone,
    Building,
    Mail,
    Calendar,
    Briefcase,
    Heart,
    Trash2,
    ArrowLeft,
    ArrowRight,
    Send,
} from "lucide-react";

// --- Style Constants ---
const STYLES = {
    button: {
        primary:
            "px-6 py-3 rounded-lg bg-gradient-to-r from-blue-600 to-blue-700 text-white font-semibold shadow-lg hover:shadow-xl hover:from-blue-700 hover:to-blue-800 transition-all duration-300 transform hover:scale-105 active:scale-95",
        secondary:
            "px-6 py-3 rounded-lg bg-gray-200 text-gray-700 font-semibold shadow hover:shadow-md hover:bg-gray-300 transition-all duration-300",
        danger: "px-3 py-2 text-red-600 hover:bg-red-50 hover:text-red-700 rounded-lg transition-all duration-300 flex items-center gap-2 font-medium",
        small: "px-4 py-2 rounded-lg bg-blue-600 text-white font-medium shadow hover:shadow-md hover:bg-blue-700 transition-all duration-300",
    },
    input: "w-full h-12 border border-gray-300 rounded-lg px-4 outline-none focus:border-blue-500 focus:shadow-md focus:shadow-blue-200 transition-all duration-300",
    photoContainer:
        "w-24 h-24 rounded-xl bg-gradient-to-br from-blue-100 to-purple-100 overflow-hidden border-2 border-blue-300 flex items-center justify-center flex-shrink-0 shadow-md",
    photoLargeContainer:
        "w-28 h-28 rounded-xl bg-gradient-to-br from-blue-100 to-purple-100 overflow-hidden border-2 border-blue-300 flex items-center justify-center flex-shrink-0 shadow-md",
    photoExtraLarge:
        "w-32 h-32 rounded-2xl bg-gradient-to-br from-blue-100 to-purple-100 overflow-hidden border-3 border-blue-300 flex items-center justify-center shadow-lg",
};

const FormStepper = ({ currentStep, totalSteps, labels, onStepClick }) => {
    const icons = [Home, User, Users, CheckCircle];
    return (
        <div className="w-full px-6 py-8">
            <div className="flex items-center justify-between max-w-5xl mx-auto">
                {labels.map((label, idx) => {
                    const stepNum = idx + 1;
                    const isActive = stepNum === currentStep;
                    const isCompleted = stepNum < currentStep;
                    const Icon = icons[idx] || CheckCircle;
                    const isClickable = stepNum <= currentStep;

                    return (
                        <React.Fragment key={stepNum}>
                            <div className="flex flex-col items-center group">
                                <button
                                    type="button"
                                    disabled={!isClickable}
                                    onClick={() =>
                                        isClickable && onStepClick(stepNum)
                                    }
                                    className={`relative w-12 h-12 sm:w-16 sm:h-16 rounded-full flex items-center justify-center font-bold transition-all duration-300 shadow-lg focus:outline-none ${
                                        isActive
                                            ? "bg-blue-600 text-white scale-110 shadow-blue-300"
                                            : isCompleted
                                              ? "bg-green-500 text-white"
                                              : "bg-gray-200 text-gray-500 cursor-not-allowed"
                                    }`}
                                    style={{
                                        cursor: isClickable
                                            ? "pointer"
                                            : "not-allowed",
                                    }}
                                >
                                    {isCompleted ? (
                                        <CheckCircle className="w-6 h-6 sm:w-7 sm:h-7" />
                                    ) : (
                                        <Icon className="w-6 h-6 sm:w-7 sm:h-7" />
                                    )}
                                </button>
                                <span
                                    className={`mt-3 text-xs sm:text-sm font-semibold text-center transition-colors duration-300 hidden sm:block ${
                                        isActive
                                            ? "text-blue-600"
                                            : isCompleted
                                              ? "text-green-600"
                                              : "text-gray-500"
                                    }`}
                                >
                                    {label}
                                </span>
                            </div>
                            {stepNum < totalSteps && (
                                <div
                                    className={`flex-1 h-1 mx-2 sm:mx-3 rounded-full transition-all duration-300 ${
                                        isCompleted
                                            ? "bg-green-500"
                                            : "bg-gray-300"
                                    }`}
                                />
                            )}
                        </React.Fragment>
                    );
                })}
            </div>
        </div>
    );
};

// --- Main Component ---
export default function RegisterFamille({
    labels: labelsProp,
}) {
    const { targetRole = 'pasteur', roleLabel = 'Pasteur' } = usePage().props;
    const labels = labelsProp ?? [roleLabel, "Responsable", "Membres", "Vérification"];
    // --- États ---
    const [step, setStep] = usePersistentState("registerPasteur_step", 1);
    const [errors, setErrors] = useState({});
    const [serverErrors, setServerErrors] = useState({});
    const {
        toasts,
        removeToast,
        success: showSuccess,
        error: showError,
        warning: showWarning,
    } = useToastWithErrorHandling();
    const [loading, setLoading] = useState(false);

    // Base de données locales
    const [classesDatabase, setClassesDatabase] = useState([]);
    const [villesDatabase, setVillesDatabase] = useState([]);

    // Recherche et Dropdowns
    const [classesSearchTerm, setClassesSearchTerm] = usePersistentState(
        "registerPasteur_classesSearchTerm",
        "",
    );
    const [_showClassesDropdown, _setShowClassesDropdown] = useState(false);
    const [villesSearchTerm, setVillesSearchTerm] = usePersistentState(
        "registerPasteur_villesSearchTerm",
        "",
    );
    const [_showVillesDropdown, _setShowVillesDropdown] = useState(false);

    // États pour l'adresse autocomplete
    const [adresseInputValue, setAdresseInputValue] = usePersistentState(
        "registerPasteur_adresseInputValue",
        "",
    );

    // Debounce pour l'adresse
    const _debouncedAdresseTerm = useDebounce(adresseInputValue, 500);

    // Données du formulaire
    const [famille, setFamille] = usePersistentState(
        "registerPasteur_famille",
        {
            nom: "",
            adresse: "",
            quartier: "",
            ville: "",
            telephone: "",
            telephone2: "",
            classe_id: null,
        },
    );

    const [responsable, setResponsable] = usePersistentState(
        "registerPasteur_responsable",
        {
            nom: "",
            prenom: "",
            email: "",
            tel: "",
            telephone2: "",
            dateNaissance: "",
            genre: "",
            relation: "",
            employment_status: "",
            profession: "",
            niveau_etude: "",
            fonction: "",
            statutMarital: "",
            dateMariage: "",
            lieuMariage: "",
            dateDivorce: "",
            lieuDivorce: "",
            dateDeces: "",
            lieuDeces: "",
            // Champs religieux - baptême
            baptise: false,
            dateBapteme: "",
            lieuBapteme: "",
            // Champs religieux - première communion
            premiereCommunion: false,
            datePremiereCommunion: "",
            lieuPremiereCommunion: "",
            // Champs religieux - mariage religieux
            marieReligieusement: false,
            dateMariageReligieux: "",
            lieuMariageReligieux: "",
            photo: null,
            photoPreview: null,
        },
        { excludeKeys: ["photo", "photoPreview"] },
    );

    const [membres, setMembres] = usePersistentState(
        "registerPasteur_membres",
        [],
    );
    const [membreTemp, setMembreTemp] = usePersistentState(
        "registerPasteur_membreTemp",
        {
            nom: "",
            prenom: "",
            email: "",
            telephone: "",
            relation: "",
            genre: "",
            dateNaissance: "",
            statutMarital: "",
            dateMariage: "",
            lieuMariage: "",
            dateDivorce: "",
            lieuDivorce: "",
            dateDeces: "",
            lieuDeces: "",
            dote: "",
            lieuDote: "",
            lienParente: "",
            // Champs religieux - baptême
            baptise: false,
            dateBapteme: "",
            lieuBapteme: "",
            // Champs religieux - première communion
            premiereCommunion: false,
            datePremiereCommunion: "",
            lieuPremiereCommunion: "",
            // Champs religieux - mariage religieux
            marieReligieusement: false,
            dateMariageReligieux: "",
            lieuMariageReligieux: "",
            fonction: "",
            fonction_id: null,
            employment_status: "",
            profession: "",
            niveau_etude: "",
            photo: null,
            photoPreview: null,
        },
        { excludeKeys: ["photo", "photoPreview"] },
    );

    const [consentement, setConsentement] = usePersistentState(
        "registerPasteur_consentement",
        false,
    );
    const [hasMembersToAdd, _setHasMembersToAdd] = usePersistentState(
        "registerPasteur_hasMembersToAdd",
        null,
    );
    const [churchRoles, setChurchRoles] = useState([]);

    // Relations filtrées selon le genre (responsable + membres)
    const [filteredRelationsResponsable, setFilteredRelationsResponsable] = useState([]);
    const [filteredRelationsMembres, setFilteredRelationsMembres] = useState([]);

    const [selectedRolesResponsable, setSelectedRolesResponsable] =
        usePersistentState("registerPasteur_selectedRolesResponsable", []);
    const [selectedMembresRoles, setSelectedMembresRoles] = usePersistentState(
        "registerPasteur_selectedMembresRoles",
        new Set(),
    );
    const [_selectedCity, _setSelectedCity] = usePersistentState(
        "registerPasteur_selectedCity",
        null,
    );

    // Refs
    const familyNameRef = useRef(null);
    const respNameRef = useRef(null);
    const respPrenomRef = useRef(null);
    const respEmailRef = useRef(null);
    const respDateNaissanceRef = useRef(null);
    const respEmploymentStatusRef = useRef(null);
    const respProfessionRef = useRef(null);
    const respStatutMaritalRef = useRef(null);
    const membreNomRef = useRef(null);
    const membrePrenomRef = useRef(null);
    const membreGenreRef = useRef(null);
    const membreDateNaissanceRef = useRef(null);
    const membreEmploymentStatusRef = useRef(null);
    const membreProfessionRef = useRef(null);
    const membreRelationRef = useRef(null);
    const membreStatutMaritalRef = useRef(null);
    const consentementRef = useRef(null);
    const classesDropdownRef = useRef(null);
    const villesDropdownRef = useRef(null);
    const pendingFocusFieldRef = useRef(null);

    // Mapping des champs aux refs pour le focus automatique.
    // Mémoïsé : les refs sont stables, l'objet garde la même identité.
    const fieldRefs = useMemo(() => ({
        "famille.nom": familyNameRef,
        "responsable.nom": respNameRef,
        "responsable.prenom": respPrenomRef,
        "responsable.email": respEmailRef,
        "responsable.dateNaissance": respDateNaissanceRef,
        "responsable.employment_status": respEmploymentStatusRef,
        "responsable.profession": respProfessionRef,
        "responsable.statutMarital": respStatutMaritalRef,
        "membre.nom": membreNomRef,
        "membre.prenom": membrePrenomRef,
        "membre.genre": membreGenreRef,
        "membre.dateNaissance": membreDateNaissanceRef,
        "membre.employment_status": membreEmploymentStatusRef,
        "membre.profession": membreProfessionRef,
        "membre.relation": membreRelationRef,
        "membre.statutMarital": membreStatutMaritalRef,
        consentement: consentementRef,
    }), [
        familyNameRef,
        respNameRef,
        respPrenomRef,
        respEmailRef,
        respDateNaissanceRef,
        respEmploymentStatusRef,
        respProfessionRef,
        respStatutMaritalRef,
        membreNomRef,
        membrePrenomRef,
        membreGenreRef,
        membreDateNaissanceRef,
        membreEmploymentStatusRef,
        membreProfessionRef,
        membreRelationRef,
        membreStatutMaritalRef,
        consentementRef,
    ]);

    const totalSteps = labels.length;

    // Fonction utilitaire pour récupérer les erreurs (locale + serveur)
    const getFieldError = (fieldName) => {
        // Vérifier les erreurs locales d'abord
        if (errors[fieldName]) {
            return errors[fieldName];
        }
        // Puis les erreurs du serveur
        if (serverErrors[fieldName]) {
            const serverError = serverErrors[fieldName];
            // Si c'est un tableau, prendre le premier message
            return Array.isArray(serverError) ? serverError[0] : serverError;
        }
        return null;
    };

    const getStepForField = (fieldName) => {
        if (!fieldName) return step;
        if (fieldName.startsWith("famille.")) return 1;
        if (fieldName.startsWith("responsable.")) return 2;
        if (
            fieldName.startsWith("membre.") ||
            fieldName.startsWith("membres") ||
            fieldName === "membres" ||
            fieldName === "membres_detailed"
        ) {
            return 3;
        }
        if (fieldName === "consentement") return totalSteps;
        return step;
    };

    const focusField = (fieldName) => {
        if (!fieldName) return;
        pendingFocusFieldRef.current = fieldName;
        const targetStep = getStepForField(fieldName);
        if (targetStep !== step) {
            setStep(targetStep);
            return;
        }

        const ref = fieldRefs[fieldName];
        if (ref?.current) {
            ref.current.focus?.();
            ref.current.scrollIntoView?.({
                behavior: "smooth",
                block: "center",
            });
            pendingFocusFieldRef.current = null;
        } else if (fieldName.startsWith("membre")) {
            document
                .querySelector("[data-member-form]")
                ?.scrollIntoView({ behavior: "smooth", block: "center" });
        }
    };

    useEffect(() => {
        const pendingField = pendingFocusFieldRef.current;
        if (!pendingField) return;

        const ref = fieldRefs[pendingField];
        if (ref?.current) {
            ref.current.focus?.();
            ref.current.scrollIntoView?.({
                behavior: "smooth",
                block: "center",
            });
            pendingFocusFieldRef.current = null;
            return;
        }

        if (pendingField.startsWith("membre")) {
            document
                .querySelector("[data-member-form]")
                ?.scrollIntoView({ behavior: "smooth", block: "center" });
        }
        // fieldRefs est recréé à chaque rendu mais l'effet est gardé par
        // pendingFocusFieldRef : aucun re-focus en cascade.
    }, [step, fieldRefs]);

    const translateErrorMessage = (msg) => {
        const text = String(msg || "").trim();
        if (!text) return "Une erreur est survenue.";

        const translations = [
            [/^The .* field is required\.?$/i, "Ce champ est obligatoire."],
            [/required/i, "Ce champ est obligatoire"],
            [/must be a valid email/i, "doit contenir un email valide"],
            [/invalid email/i, "email invalide"],
            [/field must be a date/i, "doit être une date valide"],
            [
                /field must be before today/i,
                "doit être antérieure à aujourd'hui",
            ],
            [
                /field must be before/i,
                "doit être antérieure à la date attendue",
            ],
            [
                /field must be after/i,
                "doit être postérieure à la date attendue",
            ],
            [
                /already exists|already been taken/i,
                "est déjà utilisé dans le système",
            ],
            [/already registered/i, "est déjà enregistré"],
            [/invalid/i, "est invalide"],
            [
                /network error/i,
                "Problème de connexion. Vérifiez Internet puis réessayez.",
            ],
            [/server error/i, "Erreur serveur. Veuillez réessayer."],
        ];

        let translated = text;
        translations.forEach(([pattern, replacement]) => {
            translated = translated.replace(pattern, replacement);
        });

        return translated;
    };

    const translateFieldName = (field) => {
        const fieldTranslations = {
            nom: "Nom",
            prenom: "Prénom",
            email: "Email",
            tel: "Téléphone",
            telephone: "Téléphone",
            dateNaissance: "Date de naissance",
            date_naissance: "Date de naissance",
            genre: "Genre",
            employment_status: "Statut d'emploi",
            profession: "Profession",
            fonction: "Fonction",
            fonction_professionnelle: "Fonction professionnelle",
            relation: "Lien de parenté",
            statutMarital: "Statut marital",
            statut_marital: "Statut marital",
            dateMariage: "Date du mariage",
            lieuMariage: "Lieu du mariage",
            dateDivorce: "Date du divorce",
            lieuDivorce: "Lieu du divorce",
            dateDeces: "Date du décès",
            lieuDeces: "Lieu du décès",
            dote: "Date du dot",
            lieuDote: "Lieu du dot",
            baptise: "Baptisé",
            dateBapteme: "Date de baptême",
            lieuBapteme: "Lieu de baptême",
            premiereCommunion: "Première communion",
            datePremiereCommunion: "Date de première communion",
            lieuPremiereCommunion: "Lieu de première communion",
            marieReligieusement: "Marié religieusement",
            dateMariageReligieux: "Date du mariage religieux",
            lieuMariageReligieux: "Lieu du mariage religieux",
            adresse: "Adresse",
            ville: "Ville",
            classe_id: "Classe",
            classe: "Classe",
            consentement: "Consentement",
            membres: "Membres",
        };

        return fieldTranslations[field] || field;
    };

    const buildErrorToastMessage = (
        errorMap,
        title = "Veuillez corriger les champs suivants :",
    ) => {
        const lines = Object.entries(errorMap).map(([field, message]) => {
            if (!message) return null;
            const fieldKey = field
                .replace(/^responsable\./, "")
                .replace(/^famille\./, "")
                .replace(/^membre\./, "")
                .replace(/^membres\[\d+\]\./, "");
            const label =
                field === "membres_detailed" || field === "membres"
                    ? "Membres"
                    : translateFieldName(fieldKey);
            return `- ${label} : ${translateErrorMessage(message)}`;
        });

        return [title, ...lines.filter(Boolean)].join("\n");
    };

    // --- Effets (Chargement des données) ---
    useEffect(() => {
        const fetchData = async () => {
            try {
                // Charger les classes depuis la base de données
                const classesRes = await fetch(
                    withBasePath("", "/api/classes"),
                );
                if (classesRes.ok) {
                    const classesData = await classesRes.json();
                    setClassesDatabase(
                        classesData.data && Array.isArray(classesData.data)
                            ? classesData.data
                            : Array.isArray(classesData)
                              ? classesData
                              : [],
                    );
                } else {
                    console.error(
                        "Erreur chargement classes:",
                        classesRes.status,
                    );
                    setClassesDatabase([]);
                }

                // Charger les villes depuis la base de données
                const villesRes = await fetch(withBasePath("", "/api/villes"));
                if (villesRes.ok) {
                    const villesData = await villesRes.json();
                    setVillesDatabase(
                        villesData.data && Array.isArray(villesData.data)
                            ? villesData.data
                            : Array.isArray(villesData)
                              ? villesData
                              : [],
                    );
                } else {
                    console.error(
                        "Erreur chargement villes:",
                        villesRes.status,
                    );
                    setVillesDatabase([]);
                }

                // Charger les fonctions d'église
                const rolesRes = await fetch(
                    withBasePath("", "/api/fonctions"),
                );
                if (rolesRes.ok) {
                    const rolesData = await rolesRes.json();
                    // L'API retourne { success: true, fonctions: [...], count: ... }
                    const fonctionsArray =
                        rolesData.fonctions ||
                        rolesData.data ||
                        (Array.isArray(rolesData) ? rolesData : []);
                    setChurchRoles(
                        Array.isArray(fonctionsArray) ? fonctionsArray : [],
                    );
                } else {
                    setChurchRoles([]);
                }
            } catch (error) {
                console.error("Erreur chargement données:", error);
                setClassesDatabase([]);
                setVillesDatabase([]);
                setChurchRoles([]);
            }
        };
        fetchData();
    }, []);

    // Fermer les dropdowns
    useEffect(() => {
        const handleClickOutside = (event) => {
            if (
                classesDropdownRef.current &&
                !classesDropdownRef.current.contains(event.target)
            )
                _setShowClassesDropdown(false);
            if (
                villesDropdownRef.current &&
                !villesDropdownRef.current.contains(event.target)
            )
                _setShowVillesDropdown(false);
        };
        document.addEventListener("mousedown", handleClickOutside);
        return () =>
            document.removeEventListener("mousedown", handleClickOutside);
    }, []);

    // Réinitialiser la question à chaque visite de l'étape 3
    useEffect(() => {
        if (step === 3) {
            _setHasMembersToAdd(null);
        }
        // _setHasMembersToAdd provient de usePersistentState (useState) :
        // référence stable.
    }, [step, _setHasMembersToAdd]);

    const formatName = (text) => text.toUpperCase().replace(/\s+/g, " ").trim();
    const formatPrenom = (text) => sanitizeUppercasePrenom(text);

    /**
     * Valider le format téléphone
     * UNIQUEMENT 10 chiffres exactement
     * Pas de caractères spéciaux
     */
    const isValidPhoneFormat = (phone) => {
        if (!phone) return false;
        const cleaned = phone.replace(/\D/g, "");
        // UNIQUEMENT 10 chiffres exactement
        return cleaned.length === 10;
    };

    /**
     * Formatter le numéro de téléphone
     * UNIQUEMENT les 10 premiers chiffres
     * Enlève tous les caractères non-numériques
     */
    const formatPhoneNumber = (text) => {
        // Garder UNIQUEMENT les chiffres
        const cleaned = text.replace(/\D/g, "");

        // UNIQUEMENT 10 chiffres maximum
        return cleaned.substring(0, 10);
    };

    const ajouterMembre = () => {
        const newErrors = {};

        // Champs obligatoires pour les membres
        if (!membreTemp.nom) newErrors["membre.nom"] = "Nom requis";
        if (!membreTemp.prenom) newErrors["membre.prenom"] = "Prénom requis";
        if (!membreTemp.dateNaissance)
            newErrors["membre.dateNaissance"] = "Date de naissance requise";
        if (!membreTemp.genre) newErrors["membre.genre"] = "Genre requis";
        if (!membreTemp.employment_status)
            newErrors["membre.employment_status"] = "Statut d'emploi requis";
        if (membreTemp.employment_status === "TRAVAILLEUR" && !membreTemp.profession)
            newErrors["membre.profession"] = "Profession requise";
        if (membreTemp.employment_status === "ETUDIANT" && !membreTemp.niveau_etude)
            newErrors["membre.niveau_etude"] = "Niveau d'étude requis";
        if (!membreTemp.relation)
            newErrors["membre.relation"] = "Lien de parenté requis";
        if (!membreTemp.statutMarital)
            newErrors["membre.statutMarital"] = "Statut marital requis";

        // Validation compatibilité genre / lien de parenté (côté client)
        if (membreTemp.genre && membreTemp.relation) {
            const filteredRelations = getRelationsByGender(membreTemp.genre);
            const isCompatible = filteredRelations.some(opt => opt.value === membreTemp.relation);
            if (!isCompatible) {
                newErrors["membre.relation"] = `Le lien de parenté « ${membreTemp.relation} » n'est pas compatible avec le genre ${membreTemp.genre === 'M' ? 'Masculin' : 'Féminin'}.`;
            }
        }

        // Validations conditionnelles si les champs sont présents
        if (membreTemp.email && !/^\S+@\S+\.\S+$/.test(membreTemp.email))
            newErrors["membre.email"] = "Adresse email invalide";
        if (
            membreTemp.dateNaissance &&
            new Date(membreTemp.dateNaissance) > new Date()
        )
            newErrors["membre.dateNaissance"] =
                "La date ne doit pas être dans le futur";

        // Si fourni, valider le format téléphone
        if (membreTemp.telephone && !isValidPhoneFormat(membreTemp.telephone)) {
            newErrors["membre.telephone"] =
                "Doit contenir exactement 10 chiffres";
        }

        // Valider format des champs requis
        if (membreTemp.genre && !["M", "F"].includes(membreTemp.genre))
            newErrors["membre.genre"] = "Genre invalide";
        if (
            membreTemp.statutMarital &&
            !["celibataire", "marie", "divorce", "veuf", "dot"].includes(
                membreTemp.statutMarital,
            )
        )
            newErrors["membre.statutMarital"] = "Statut marital invalide";
        if (membreTemp.employment_status === "TRAVAILLEUR" && membreTemp.profession && membreTemp.profession.trim().length < 2)
            newErrors["membre.profession"] = "Profession trop courte";

        // Vérifier conditions statut marital
        if (membreTemp.statutMarital === "marie") {
            if (!membreTemp.dateMariage)
                newErrors["membre.dateMariage"] = "Date requise";
            if (!membreTemp.lieuMariage)
                newErrors["membre.lieuMariage"] = "Lieu requis";
        }
        if (membreTemp.statutMarital === "divorce") {
            if (!membreTemp.dateDivorce)
                newErrors["membre.dateDivorce"] = "Date requise";
            if (!membreTemp.lieuDivorce)
                newErrors["membre.lieuDivorce"] = "Lieu requis";
        }
        if (membreTemp.statutMarital === "veuf") {
            if (!membreTemp.dateDeces)
                newErrors["membre.dateDeces"] = "Date requise";
            if (!membreTemp.lieuDeces)
                newErrors["membre.lieuDeces"] = "Lieu requis";
        }
        if (membreTemp.statutMarital === "dot") {
            if (!membreTemp.dote) newErrors["membre.dote"] = "Date requise";
            if (!membreTemp.lieuDote)
                newErrors["membre.lieuDote"] = "Lieu requis";
        }

        // Validation des champs religieux si cochés
        if (membreTemp.baptise) {
            if (!membreTemp.dateBapteme)
                newErrors["membre.dateBapteme"] = "Date de baptême requise";
            if (!membreTemp.lieuBapteme)
                newErrors["membre.lieuBapteme"] = "Lieu de baptême requis";
        }
        if (membreTemp.premiereCommunion) {
            if (!membreTemp.datePremiereCommunion)
                newErrors["membre.datePremiereCommunion"] =
                    "Date de première communion requise";
            if (!membreTemp.lieuPremiereCommunion)
                newErrors["membre.lieuPremiereCommunion"] =
                    "Lieu de première communion requis";
        }
        if (membreTemp.marieReligieusement) {
            if (!membreTemp.dateMariageReligieux)
                newErrors["membre.dateMariageReligieux"] =
                    "Date du mariage religieux requise";
            if (!membreTemp.lieuMariageReligieux)
                newErrors["membre.lieuMariageReligieux"] =
                    "Lieu du mariage religieux requis";
        }

        if (Object.keys(newErrors).length > 0) {
            setErrors(newErrors);
            return;
        }

        // Ajouter le membre à la liste
        setMembres([...membres, { ...membreTemp }]);

        // Afficher toast avec bouton Modifier
        const memberToEdit = { ...membreTemp };
        showSuccess("Membre ajouté avec succès !", 0, {
            label: "Modifier",
            onClick: () => {
                setMembreTemp(memberToEdit);
                document
                    .querySelector("[data-member-form]")
                    ?.scrollIntoView({ behavior: "smooth" });
            },
        });

        // Reset après 1.5s
        setTimeout(() => {
            setMembreTemp({
                nom: "",
                prenom: "",
                email: "",
                telephone: "",
                relation: "",
                genre: "",
                dateNaissance: "",
                statutMarital: "",
                dateMariage: "",
                lieuMariage: "",
                dateDivorce: "",
                lieuDivorce: "",
                dateDeces: "",
                lieuDeces: "",
                dateDote: "",
                lieuDote: "",
                baptise: false,
                dateBapteme: "",
                lieuBapteme: "",
                premiereCommunion: false,
                datePremiereCommunion: "",
                lieuPremiereCommunion: "",
                marieReligieusement: false,
                dateMariageReligieux: "",
                lieuMariageReligieux: "",
                fonction: "",
                fonction_id: null,
                employment_status: "",
                profession: "",
                niveau_etude: "",
                photo: null,
                photoPreview: null,
            });
            setErrors({});
        }, 1500);
    };

    const supprimerMembre = (index) => {
        setMembres(membres.filter((_, i) => i !== index));
    };

    const handlePhotoChange = (e, type) => {
        const file = e.target.files && e.target.files[0];
        if (file) {
            // Validation MIME types - Alignée sur backend CM-020 : mimes:jpeg,png,jpg|max:5120
            const allowedTypes = ['image/jpeg', 'image/png', 'image/jpg'];
            if (!allowedTypes.includes(file.type)) {
                showWarning("Format non autorisé. Formats acceptés : JPEG, PNG, JPG");
                return;
            }
            if (file.size > 5 * 1024 * 1024) {
                showWarning("Le fichier est trop volumineux (max 5MB).");
                return;
            }
            const preview = URL.createObjectURL(file);
            if (type === "responsable") {
                if (responsable.photoPreview)
                    URL.revokeObjectURL(responsable.photoPreview);
                setResponsable({
                    ...responsable,
                    photo: file,
                    photoPreview: preview,
                });
            } else {
                if (membreTemp.photoPreview)
                    URL.revokeObjectURL(membreTemp.photoPreview);
                setMembreTemp({
                    ...membreTemp,
                    photo: file,
                    photoPreview: preview,
                });
            }
        }
    };

    // Validation stricte
    const validateStep = (s) => {
        const newErrors = {};

        if (s === 1) {
            if (!famille.nom) newErrors["famille.nom"] = "Requis";
            if (!famille.quartier) newErrors["famille.quartier"] = "Requis";
            if (!famille.ville)
                newErrors["famille.ville"] =
                    "Veuillez sélectionner une ville dans la liste.";
            if (!famille.telephone) {
                newErrors["famille.telephone"] = "Requis";
            } else if (!isValidPhoneFormat(famille.telephone)) {
                newErrors["famille.telephone"] =
                    "Doit contenir exactement 10 chiffres";
            }
            if (!famille.classe_id)
                newErrors["famille.classe_id"] =
                    "Veuillez sélectionner une classe.";
        }
        if (s === 2) {
            if (!responsable.nom) newErrors["responsable.nom"] = "Requis";
            if (!responsable.prenom) newErrors["responsable.prenom"] = "Requis";
            if (!responsable.email) newErrors["responsable.email"] = "Requis";
            else if (!/^\S+@\S+\.\S+$/.test(responsable.email))
                newErrors["responsable.email"] = "Email invalide";
            if (!responsable.tel) {
                newErrors["responsable.tel"] = "Requis";
            } else if (!isValidPhoneFormat(responsable.tel)) {
                newErrors["responsable.tel"] =
                    "Doit contenir exactement 10 chiffres";
            }
            if (!responsable.dateNaissance)
                newErrors["responsable.dateNaissance"] = "Requis";
            if (!responsable.genre) newErrors["responsable.genre"] = "Requis";
            if (!responsable.employment_status)
                newErrors["responsable.employment_status"] =
                    "Statut d'emploi requis";
            if (responsable.employment_status === "TRAVAILLEUR" && !responsable.profession)
                newErrors["responsable.profession"] = "Requis";
            if (responsable.employment_status === "ETUDIANT" && !responsable.niveau_etude)
                newErrors["responsable.niveau_etude"] = "Niveau d'étude requis";
            if (!responsable.statutMarital)
                newErrors["responsable.statutMarital"] = "Requis";

            // Validation compatibilité genre / lien de parenté (côté client)
            if (responsable.genre && responsable.relation) {
                const filteredRelations = getRelationsByGender(responsable.genre);
                const isCompatible = filteredRelations.some(opt => opt.value === responsable.relation);
                if (!isCompatible) {
                    newErrors["responsable.relation"] = `Le lien de parenté « ${responsable.relation} » n'est pas compatible avec le genre ${responsable.genre === 'M' ? 'Masculin' : 'Féminin'}.`;
                }
            } else if (!responsable.genre && responsable.relation) {
                newErrors["responsable.relation"] = "Le lien de parenté ne peut pas être défini sans avoir sélectionné un genre.";
            }

            // Validation des champs religieux si cochés
            if (responsable.baptise) {
                if (!responsable.dateBapteme)
                    newErrors["responsable.dateBapteme"] =
                        "Date de baptême requise";
                if (!responsable.lieuBapteme)
                    newErrors["responsable.lieuBapteme"] =
                        "Lieu de baptême requis";
            }
            if (responsable.premiereCommunion) {
                if (!responsable.datePremiereCommunion)
                    newErrors["responsable.datePremiereCommunion"] =
                        "Date de première communion requise";
                if (!responsable.lieuPremiereCommunion)
                    newErrors["responsable.lieuPremiereCommunion"] =
                        "Lieu de première communion requis";
            }
            if (responsable.marieReligieusement) {
                if (!responsable.dateMariageReligieux)
                    newErrors["responsable.dateMariageReligieux"] =
                        "Date du mariage religieux requise";
                if (!responsable.lieuMariageReligieux)
                    newErrors["responsable.lieuMariageReligieux"] =
                        "Lieu du mariage religieux requis";
            }
        }
        if (s === 3) {
            // Si l'utilisateur a choisi d'ajouter des membres, les valider
            if (hasMembersToAdd === true) {
                if (membres.length === 0) {
                    newErrors["membres"] =
                        "Veuillez ajouter au moins un membre de la famille";
                } else {
                    // Valider que chaque membre a les champs requis
                    membres.forEach((m, idx) => {
                        if (!m.dateNaissance) {
                            newErrors[`membres[${idx}].dateNaissance`] =
                                "Date de naissance requise";
                        } else if (new Date(m.dateNaissance) > new Date())
                            newErrors[`membres[${idx}].dateNaissance`] =
                                "La date ne doit pas être dans le futur";
                        if (!m.nom) {
                            newErrors[`membres[${idx}].nom`] = "Nom requis";
                        }
                    });
                }
            }
            // Si l'utilisateur a dit "Non", pas besoin de valider les membres
        }

        setErrors(newErrors);
        if (Object.keys(newErrors).length > 0) {
            const firstErrorField = Object.keys(newErrors)[0];
            showError(buildErrorToastMessage(newErrors));
            focusField(firstErrorField);
            return false;
        }
        return true;
    };

    const handleSubmit = async (e) => {
        if (e) e.preventDefault();

        // Validation complète avant soumission
        const validationErrors = {};

        // Valider le responsable
        if (!responsable.nom)
            validationErrors["responsable.nom"] = "Nom du responsable requis";
        if (!responsable.prenom)
            validationErrors["responsable.prenom"] =
                "Prénom du responsable requis";
        if (!responsable.email || !/^\S+@\S+\.\S+$/.test(responsable.email))
            validationErrors["responsable.email"] = "Email valide requis";
        if (!responsable.dateNaissance)
            validationErrors["responsable.dateNaissance"] =
                "Date de naissance requise";
        if (!responsable.employment_status)
            validationErrors["responsable.employment_status"] =
                "Statut d'emploi du responsable requis";
        if (responsable.employment_status === "TRAVAILLEUR" && !responsable.profession)
            validationErrors["responsable.profession"] = "Profession du responsable requise";
        if (responsable.employment_status === "ETUDIANT" && !responsable.niveau_etude)
            validationErrors["responsable.niveau_etude"] = "Niveau d'étude du responsable requis";

        // Valider les membres s'ils sont requis
        if (hasMembersToAdd === true) {
            if (membres.length === 0) {
                validationErrors["membres"] =
                    "Veuillez ajouter au moins un membre";
            } else {
                let memberErrors = [];
                membres.forEach((m, idx) => {
                    if (!m.nom) {
                        memberErrors.push(`Membre ${idx + 1}: Nom requis`);
                        }
                    if (!m.prenom) {
                        memberErrors.push(`Membre ${idx + 1}: Prénom requis`);
                        }
                    if (!m.dateNaissance) {
                        memberErrors.push(
                            `Membre ${idx + 1}: Date de naissance requise`,
                        );
                        } else if (new Date(m.dateNaissance) > new Date()) {
                        memberErrors.push(
                            `Membre ${idx + 1}: La date ne doit pas être dans le futur`,
                        );
                        }
                    if (!m.relation) {
                        memberErrors.push(
                            `Membre ${idx + 1}: Relation requise`,
                        );
                        }
                    if (!m.genre) {
                        memberErrors.push(`Membre ${idx + 1}: Genre requis`);
                        }
                    if (!m.statutMarital) {
                        memberErrors.push(
                            `Membre ${idx + 1}: Statut marital requis`,
                        );
                        }
                    if (!m.employment_status) {
                        memberErrors.push(
                            `Membre ${idx + 1}: Statut d'emploi requis`,
                        );
                        }
                    if (m.employment_status === "TRAVAILLEUR" && !m.profession) {
                        memberErrors.push(
                            `Membre ${idx + 1}: Profession requise`,
                        );
                        }
                    if (m.employment_status === "ETUDIANT" && !m.niveau_etude) {
                        memberErrors.push(
                            `Membre ${idx + 1}: Niveau d'étude requis`,
                        );
                        }
                });
                if (memberErrors.length > 0) {
                    validationErrors["membres_detailed"] =
                        memberErrors.join("\n");
                }
            }
        }

        // Afficher les erreurs s'il y en a
        if (Object.keys(validationErrors).length > 0) {
            setErrors(validationErrors);
            focusField(Object.keys(validationErrors)[0]);
            showError(buildErrorToastMessage(validationErrors));
            return;
        }
        setErrors({});

        // Valider toutes les étapes
        for (let s = 1; s <= totalSteps; s++) {
            if (!validateStep(s)) {
                setStep(s);
                return;
            }
        }

        if (!consentement) {
            showWarning(
                "Veuillez accepter le consentement avant de continuer.",
            );
            focusField("consentement");
            return;
        }

        setLoading(true);

        const formData = new FormData();

        // --- 1. Famille (avec nettoyage téléphone) ---
        Object.entries(famille).forEach(([k, v]) => {
            // On n'envoie pas les ID vides
            if (
                (k === "classe_id" || k === "ville") &&
                (!v || v === "" || v === null)
            )
                return;

            // Ne pas envoyer les valeurs null/undefined/vides
            if (v === null || v === undefined || v === "") {
                return;
            }

            let valueToSend = v;

            // CORRECTION : On enlève le préfixe "225" si présent pour le téléphone
            if ((k === "telephone" || k === "telephone2") && valueToSend) {
                valueToSend = valueToSend.toString().replace(/^225/, "");
            }

            // Convertir les booléens en 1/0 pour FormData
            if (typeof valueToSend === "boolean") {
                valueToSend = valueToSend ? "1" : "0";
            }

            formData.append(`famille[${k}]`, valueToSend);
        });

        // --- 2. Responsable (avec nettoyage téléphone) ---
        Object.entries(responsable).forEach(([k, v]) => {
            if (k === "photoPreview" || k === "fonction") {
                return;
            }

            if (k === "photo") {
                // Accepter File ou URL déjà uploadée (et ignorer blob: local preview)
                const photoValue = v || responsable.photoPreview || null;
                if (photoValue instanceof File) {
                    formData.append(`responsable[photo]`, photoValue);
                } else if (
                    typeof photoValue === "string" &&
                    photoValue &&
                    !photoValue.startsWith("blob:")
                ) {
                    formData.append(`responsable[photo]`, photoValue);
                }
            } else {
                let valueToSend = v ?? "";

                // CORRECTION : On enlève le préfixe "225" pour le téléphone du responsable
                if (k === "tel" && valueToSend) {
                    valueToSend = valueToSend.toString().replace(/^225/, "");
                }

                // Convertir les booléens en 1/0 pour FormData
                if (typeof valueToSend === "boolean") {
                    valueToSend = valueToSend ? "1" : "0";
                }

                formData.append(`responsable[${k}]`, valueToSend);
            }
        });

        // Envoyer les fonctions du responsable comme tableau
        selectedRolesResponsable.forEach((id) => {
            formData.append("responsable[fonction_ids][]", id);
        });

        // --- 3. Membres - Valider et envoyer ---
        if (membres.length > 0) {

            // Valider les données des membres AVANT envoi
            const membreValidationErrors = {};
            membres.forEach((m, i) => {
                // Chequer que les champs requis ne sont pas vides ou null
                if (!m.nom || m.nom.toString().trim() === "") {
                    membreValidationErrors[`membres[${i}].nom`] = "Nom vide";
                }
                if (!m.prenom || m.prenom.toString().trim() === "") {
                    membreValidationErrors[`membres[${i}].prenom`] =
                        "Prénom vide";
                }
                if (!m.dateNaissance) {
                    membreValidationErrors[`membres[${i}].dateNaissance`] =
                        "Date de naissance vide";
                }
                if (!m.genre) {
                    membreValidationErrors[`membres[${i}].genre`] =
                        "Genre vide";
                }
                if (!m.employment_status) {
                    membreValidationErrors[`membres[${i}].employment_status`] =
                        "Statut d'emploi vide";
                }
                if (m.employment_status === "TRAVAILLEUR" && (!m.profession || m.profession.toString().trim() === "")) {
                    membreValidationErrors[`membres[${i}].profession`] =
                        "Profession vide";
                }
                if (m.employment_status === "ETUDIANT" && !m.niveau_etude) {
                    membreValidationErrors[`membres[${i}].niveau_etude`] =
                        "Niveau d'étude vide";
                }
                if (!m.relation || m.relation.toString().trim() === "") {
                    membreValidationErrors[`membres[${i}].relation`] =
                        "Relation vide";
                }
                if (!m.statutMarital) {
                    membreValidationErrors[`membres[${i}].statutMarital`] =
                        "Statut marital vide";
                }
            });

            if (Object.keys(membreValidationErrors).length > 0) {
                console.error(
                    "Erreurs validation données membres:",
                    membreValidationErrors,
                );
                const firstMemberError = Object.keys(
                    membreValidationErrors,
                )[0]?.replace(/^membres\[\d+\]\./, "membre.");
                showError(
                    buildErrorToastMessage(
                        membreValidationErrors,
                        "Certaines informations des membres sont incompl?tes :",
                    ),
                );
                focusField(firstMemberError || "membre.nom");
                setLoading(false);
                return;
            }

            membres.forEach((m, i) => {
                Object.entries(m).forEach(([k, v]) => {
                    // Ne pas envoyer les champs vides, surtout pas les photos vides
                    if (v === null || v === undefined || v === "") {
                        return;
                    }

                    if (k === "photo") {
                        // Accepter File ou URL déjà uploadée (et ignorer blob: local preview)
                        const photoValue = v || m.photoPreview || null;
                        if (photoValue instanceof File) {
                            formData.append(`membres[${i}][photo]`, photoValue);
                        } else if (
                            typeof photoValue === "string" &&
                            photoValue &&
                            !photoValue.startsWith("blob:")
                        ) {
                            formData.append(`membres[${i}][photo]`, photoValue);
                        }
                    } else if (k === "fonction_ids" && Array.isArray(v)) {
                        v.forEach((id) => {
                            formData.append(`membres[${i}][fonction_ids][]`, id);
                        });
                    } else if (k !== "photoPreview" && k !== "fonction") {
                        // Nettoyer le téléphone si présent
                        let valueToSend = v;
                        if (k === "telephone" && valueToSend) {
                            valueToSend = valueToSend
                                .toString()
                                .replace(/^225/, "");
                        }

                        // Convertir les booléens en 1/0 pour FormData
                        if (typeof valueToSend === "boolean") {
                            valueToSend = valueToSend ? "1" : "0";
                        }

                        // Envoyer la valeur trimée si string, sinon la valeur
                        if (typeof valueToSend === "string") {
                            valueToSend = valueToSend.trim();
                        }
                        formData.append(`membres[${i}][${k}]`, valueToSend);
                    }
                });
            });
        }

        formData.append("type", targetRole);
        formData.append("consentement", consentement ? "1" : "0");

        // Récupérer et ajouter le token CSRF au FormData
        let csrfToken = document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute("content");

        // Fallback si la meta n'existe pas - chercher dans window.axios
        if (
            !csrfToken &&
            window.axios?.defaults?.headers?.common?.["X-CSRF-TOKEN"]
        ) {
            csrfToken = window.axios.defaults.headers.common["X-CSRF-TOKEN"];
        }

        // Ajouter le token CSRF au FormData
        if (csrfToken) {
            formData.append("_token", csrfToken);
        }

        try {
            // Ne pas définir Content-Type - axios le fera automatiquement
            const headers = {};

            // Ajouter le token CSRF au header aussi (double sécurité)
            if (csrfToken) {
                headers["X-CSRF-TOKEN"] = csrfToken;
            }

            const apiRoute = withBasePath(
                "",
                targetRole === 'bureau_conducteur'
                    ? "/admin/inscriptions/bureau-conducteur"
                    : "/admin/inscriptions/pasteur",
            );
            const res = await axios.post(
                apiRoute,
                formData,
                {
                    headers: headers,
                },
            );

            // Succès
            const message =
                res.data?.message || "Inscription soumise avec succès !";
            showSuccess(message);

            // Reset du formulaire
            setStep(1);
            setFamille({
                nom: "",
                adresse: "",
                quartier: "",
                ville: "",
                telephone: "",
                telephone2: "",
                classe_id: null,
            });
            setResponsable({
                nom: "",
                prenom: "",
                email: "",
                tel: "",
                telephone2: "",
                dateNaissance: "",
                genre: "",
                lienParente: "",
                employment_status: "",
                profession: "",
                niveau_etude: "",
                fonction: "",
                statutMarital: "",
                dateMariage: "",
                lieuMariage: "",
                dateDivorce: "",
                lieuDivorce: "",
                dateDeces: "",
                lieuDeces: "",
                baptise: false,
                dateBapteme: "",
                lieuBapteme: "",
                premiereCommunion: false,
                datePremiereCommunion: "",
                lieuPremiereCommunion: "",
                marieReligieusement: false,
                dateMariageReligieux: "",
                lieuMariageReligieux: "",
                photo: null,
                photoPreview: null,
            });
            setMembres([]);
            setMembreTemp({
                nom: "",
                prenom: "",
                email: "",
                telephone: "",
                relation: "",
                genre: "",
                dateNaissance: "",
                statutMarital: "",
                dateMariage: "",
                lieuMariage: "",
                dateDivorce: "",
                lieuDivorce: "",
                dateDeces: "",
                lieuDeces: "",
                dote: "",
                lieuDote: "",
                lienParente: "",
                baptise: false,
                dateBapteme: "",
                lieuBapteme: "",
                premiereCommunion: false,
                datePremiereCommunion: "",
                lieuPremiereCommunion: "",
                marieReligieusement: false,
                dateMariageReligieux: "",
                lieuMariageReligieux: "",
                fonction: "",
                fonction_id: null,
                employment_status: "",
                profession: "",
                niveau_etude: "",
                photo: null,
                photoPreview: null,
            });
            setConsentement(false);
            _setSelectedCity(null);
            setClassesSearchTerm("");
            setVillesSearchTerm("");
            setAdresseInputValue("");
            setSelectedRolesResponsable([]);
            setSelectedMembresRoles(new Set());

            // Effacer les données sauvegardées après soumission réussie
            clearFormPersistedData("registerFamille_");
            localStorage.removeItem("registerWelcomeState");
        } catch (err) {
            console.error(
                "ERREUR LORS DE LA SOUMISSION",
                {
                    status: err?.response?.status,
                    statusText: err?.response?.statusText,
                    message: err?.message,
                },
            );

            /**
             * Fonction pour traduire les messages d'erreur en français
             */
            const translateErrorMessage = (msg) => {
                const translations = {
                    "field is required": "ce champ est obligatoire",
                    "field must be a date": "doit être une date valide",
                    "field must be a date before today":
                        "doit être une date avant aujourd'hui",
                    "field must be before": "doit être avant",
                    "field must be after": "doit être après",
                    "field must be a valid email": "doit être un email valide",
                    "field is invalid": "format invalide",
                    "field already exists": "est déjà utilisé",
                    "field must match the format": "format incorrect",
                    "field must contain exactly": "doit contenir exactement",
                    "field must be at least": "doit contenir au minimum",
                    "The.*field has already been taken":
                        "est déjà utilisé dans le système",
                    "already registered": "est déjà enregistré",
                };

                let translated = msg;
                for (const [key, value] of Object.entries(translations)) {
                    const regex = new RegExp(key, "gi");
                    translated = translated.replace(regex, value);
                }
                return translated;
            };

            /**
             * Fonction pour traduire les noms de champs en français
             */
            const translateFieldName = (field) => {
                const fieldTranslations = {
                    nom: "Nom",
                    prenom: "Prénom",
                    email: "Email",
                    tel: "Téléphone",
                    telephone: "Téléphone",
                    dateNaissance: "Date de naissance",
                    date_naissance: "Date de naissance",
                    genre: "Genre",
                    employment_status: "Statut d'emploi",
                    profession: "Profession",
                    fonction: "Fonction",
                    fonction_professionnelle: "Fonction professionnelle",
                    relation: "Lien de parenté",
                    statutMarital: "Statut marital",
                    statut_marital: "Statut marital",
                    dateMariage: "Date du mariage",
                    lieuMariage: "Lieu du mariage",
                    dateDivorce: "Date du divorce",
                    lieuDivorce: "Lieu du divorce",
                    dateDeces: "Date du décès",
                    lieuDeces: "Lieu du décès",
                    dote: "Date du dot",
                    lieuDote: "Lieu du dot",
                    baptise: "Baptisé",
                    dateBapteme: "Date de baptême",
                    lieuBapteme: "Lieu de baptême",
                    premiereCommunion: "Première communion",
                    datePremiereCommunion: "Date de première communion",
                    lieuPremiereCommunion: "Lieu de première communion",
                    marieReligieusement: "Marié religieusement",
                    dateMariageReligieux: "Date du mariage religieux",
                    lieuMariageReligieux: "Lieu du mariage religieux",
                    adresse: "Adresse",
                    ville: "Ville",
                    classe_id: "Classe",
                    classe: "Classe",
                    consentement: "Consentement",
                };

                return fieldTranslations[field] || field;
            };

            const responseData = err?.response?.data || {};

            // Récupérer TOUTES les sources d'erreurs possibles
            const apiErrors = responseData.errors || {};
            const apiMessage = responseData.message;
            const apiDetails = responseData.details;
            const apiError = responseData.error;

            let errorDisplayMessage = "ERREURS DE VALIDATION DETECTÉES\n";
            let errorCount = 0;
            let hasErrors = false;

            // 1. Afficher les erreurs structurées (errors object)
            if (Object.keys(apiErrors).length > 0) {
                hasErrors = true;
                console.error("Erreurs structurées:", apiErrors);

                const errorsByType = {
                    responsable: [],
                    famille: [],
                    membres: [],
                };

                Object.entries(apiErrors).forEach(([field, messages]) => {
                    // Catégoriser par type
                    if (field.startsWith("responsable.")) {
                        errorsByType.responsable.push({ field, messages });
                    } else if (field.startsWith("famille.")) {
                        errorsByType.famille.push({ field, messages });
                    } else if (field.startsWith("membres.")) {
                        errorsByType.membres.push({ field, messages });
                    }
                });

                // Afficher les erreurs par section
                if (errorsByType.famille.length > 0) {
                    errorDisplayMessage += "\nINFORMATIONS DE LA FAMILLE:\n";
                    errorsByType.famille.forEach(({ field, messages }) => {
                        const fieldName = translateFieldName(
                            field.replace("famille.", ""),
                        );
                        const msgList = Array.isArray(messages)
                            ? messages
                                  .map((m) => translateErrorMessage(m))
                                  .join(", ")
                            : translateErrorMessage(messages);
                        errorDisplayMessage += `  - ${fieldName}: ${msgList}\n`;
                        errorCount++;
                    });
                }

                if (errorsByType.responsable.length > 0) {
                    errorDisplayMessage += "\nINFORMATIONS DU PASTEUR:\n";
                    errorsByType.responsable.forEach(({ field, messages }) => {
                        const fieldName = translateFieldName(
                            field.replace("responsable.", ""),
                        );
                        const msgList = Array.isArray(messages)
                            ? messages
                                  .map((m) => translateErrorMessage(m))
                                  .join(", ")
                            : translateErrorMessage(messages);
                        errorDisplayMessage += `  - ${fieldName}: ${msgList}\n`;
                        errorCount++;
                    });
                }

                if (errorsByType.membres.length > 0) {
                    errorDisplayMessage += "\nINFORMATIONS DES MEMBRES:\n";
                    const grouped = {};
                    errorsByType.membres.forEach(({ field, messages }) => {
                        const match = field.match(/membres\.(\d+)\.(.*)/);
                        if (match) {
                            const idx = parseInt(match[1]) + 1;
                            const fieldName = match[2];
                            if (!grouped[idx]) grouped[idx] = [];
                            const translatedField =
                                translateFieldName(fieldName);
                            const msgList = Array.isArray(messages)
                                ? messages
                                      .map((m) => translateErrorMessage(m))
                                      .join(", ")
                                : translateErrorMessage(messages);
                            grouped[idx].push(`${translatedField}: ${msgList}`);
                            errorCount++;
                        }
                    });

                    Object.entries(grouped).forEach(([idx, errors]) => {
                        errorDisplayMessage += `  Membre ${idx}:\n`;
                        errors.forEach((err) => {
                            errorDisplayMessage += `    - ${err}\n`;
                        });
                    });
                }

                // Focus automatique sur le premier champ en erreur
                const firstErrorField = Object.keys(apiErrors)[0];
                if (
                    firstErrorField &&
                    fieldRefs[firstErrorField] &&
                    fieldRefs[firstErrorField].current
                ) {
                    fieldRefs[firstErrorField].current.focus();
                    fieldRefs[firstErrorField].current.scrollIntoView({
                        behavior: "smooth",
                        block: "center",
                    });
                }
            }

            // 2. Afficher les détails si présents (cas Backend Laravel)
            if (apiDetails) {
                hasErrors = true;
                console.error("Détails d'erreur:", apiDetails);
                errorDisplayMessage += `\n${translateErrorMessage(apiDetails)}\n`;
            }

            // 3. Afficher le message d'erreur général
            if (apiMessage && !hasErrors) {
                hasErrors = true;
                console.error("Message d'erreur:", apiMessage);
                errorDisplayMessage += `\n${translateErrorMessage(apiMessage)}\n`;
            }

            // 4. Afficher l'erreur générale (error field)
            if (apiError && !hasErrors) {
                hasErrors = true;
                console.error("Erreur générale:", apiError);
                errorDisplayMessage += `\n${translateErrorMessage(apiError)}\n`;
            }

            // 5. Si rien d'autre, afficher le message d'erreur standard
            if (!hasErrors) {
                errorDisplayMessage =
                    "Une erreur est survenue lors de la soumission.\n\nVeuillez vérifier vos informations et réessayer.";
                if (err?.message && err.message !== "Network Error") {
                    errorDisplayMessage += `\n\nDétail: ${err.message}`;
                }
            }

            // Ajouter un résumé au début
            if (errorCount > 0) {
                errorDisplayMessage = `${errorCount} erreur(s) détectée(s)\n${errorDisplayMessage}`;
            }

            console.error(
                "Message final d'erreur à afficher:",
                errorDisplayMessage,
            );
            showError(errorDisplayMessage);
            setServerErrors(apiErrors);

            // Essayer de revenir à une étape pertinente selon l'erreur
            if (errorDisplayMessage.includes("Membre")) {
                setStep(3); // Aller à l'étape des membres
            } else if (
                errorDisplayMessage.includes("Pasteur") ||
                errorDisplayMessage.includes("responsable")
            ) {
                setStep(2); // Aller à l'étape du pasteur
            } else if (
                errorDisplayMessage.includes("Famille") ||
                errorDisplayMessage.includes("famille")
            ) {
                setStep(1); // Aller à l'étape de la famille
            }
        } finally {
            setLoading(false);
        }
    };

    const _filteredClasses = classesDatabase.filter((c) =>
        c.nom.toLowerCase().includes(classesSearchTerm.toLowerCase()),
    );
    const _filteredVilles = villesDatabase.filter((v) =>
        v.nom.toLowerCase().includes(villesSearchTerm.toLowerCase()),
    );

    // Helper pour aller à l'étape suivante
    const goToNextStep = () => {
        if (validateStep(step)) {
            setStep(step + 1);
        }
    };

    // Helper pour aller à l'étape précédente
    const goToPrevStep = () => {
        setStep(step - 1);
    };

    const renderStepForm = () => {
        switch (step) {
            case 1:
                return (
                    <div className="space-y-6 animate-fadeIn">
                        <FormField
                            label="Nom de la famille"
                            icon={Home}
                            required
                        >
                            <input
                                ref={familyNameRef}
                                className="w-full h-12 border border-gray-300 rounded-lg px-4 focus:ring-2 focus:ring-blue-500 outline-none uppercase"
                                value={famille.nom}
                                onChange={(e) =>
                                    setFamille({
                                        ...famille,
                                        nom: formatName(e.target.value),
                                    })
                                }
                                placeholder="EX: FAMILLE KOUAME"
                            />
                            {errors["famille.nom"] && (
                                <p className="text-red-500 text-xs mt-1">
                                    {errors["famille.nom"]}
                                </p>
                            )}
                        </FormField>

                        <FormField label="Adresse" icon={MapPin}>
                            <AddressAutocomplete
                                value={famille.adresse}
                                onChange={(value) =>
                                    setFamille({ ...famille, adresse: value })
                                }
                                onAddressSelect={(addressDetails) => {
                                    setFamille({
                                        ...famille,
                                        adresse: addressDetails.full_address,
                                    });
                                }}
                            />
                        </FormField>

                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <FormField label="Quartier" icon={MapPin} required>
                                <input
                                    className="w-full h-12 border border-gray-300 rounded-lg px-4 outline-none"
                                    placeholder="Ex: Riviera, Plateau, Yopougon..."
                                    value={famille.quartier}
                                    onChange={(e) =>
                                        setFamille({
                                            ...famille,
                                            quartier: e.target.value,
                                        })
                                    }
                                />
                            </FormField>
                            <FormField label="Ville" icon={Building} required>
                                <Select2Single
                                    id="famille_ville"
                                    name="famille_ville"
                                    value={famille.ville}
                                    onChange={(e) => {
                                        setFamille({
                                            ...famille,
                                            ville: e.target.value
                                                ? parseInt(
                                                      e.target.value,
                                                      10,
                                                  )
                                                : null,
                                        });
                                    }}
                                    options={buildVilleOptions(villesDatabase)}
                                    placeholder="Sélectionner une ville"
                                    hasError={Boolean(errors["famille.ville"])}
                                />
                                {errors["famille.ville"] && (
                                    <p className="text-red-500 text-xs mt-1">
                                        {errors["famille.ville"]}
                                    </p>
                                )}
                            </FormField>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <FormField label="Téléphone" icon={Phone} required>
                                <div className="flex">
                                    <span className="bg-gray-100 border border-gray-300 border-r-0 rounded-l-lg px-3 flex items-center text-gray-600">
                                        +225
                                    </span>
                                    <input
                                        type="tel"
                                        className="flex-1 h-12 border border-gray-300 rounded-r-lg px-4 outline-none"
                                        placeholder="0102030405"
                                        maxLength="10"
                                        value={famille.telephone}
                                        onChange={(e) =>
                                            setFamille({
                                                ...famille,
                                                telephone: formatPhoneNumber(
                                                    e.target.value,
                                                ),
                                            })
                                        }
                                    />
                                </div>
                                {errors["famille.telephone"] && (
                                    <p className="text-red-500 text-xs mt-1">
                                        {errors["famille.telephone"]}
                                    </p>
                                )}
                            </FormField>
                            <FormField label="Téléphone 2" icon={Phone}>
                                <div className="flex">
                                    <span className="bg-gray-100 border border-gray-300 border-r-0 rounded-l-lg px-3 flex items-center text-gray-600">
                                        +225
                                    </span>
                                    <input
                                        className="flex-1 h-12 border border-gray-300 rounded-r-lg px-4 outline-none"
                                        placeholder="Optionnel (10 chiffres)"
                                        maxLength="10"
                                        value={famille.telephone2 || ""}
                                        onChange={(e) =>
                                            setFamille({
                                                ...famille,
                                                telephone2: formatPhoneNumber(
                                                    e.target.value,
                                                ),
                                            })
                                        }
                                    />
                                </div>
                            </FormField>
                        </div>

                        <FormField
                            label="Classe de la famille"
                            icon={BookOpen}
                            required
                        >
                            <Select2Single
                                id="classe_id_select"
                                name="classe_id"
                                value={famille.classe_id || ""}
                                onChange={(e) =>
                                    setFamille({
                                        ...famille,
                                        classe_id: e.target.value
                                            ? parseInt(e.target.value, 10)
                                            : null,
                                    })
                                }
                                options={buildClasseOptions(classesDatabase)}
                                placeholder="Sélectionner une classe"
                                hasError={Boolean(errors["famille.classe_id"])}
                            />
                            {errors["famille.classe_id"] && (
                                <p className="text-red-500 text-xs mt-1">
                                    {errors["famille.classe_id"]}
                                </p>
                            )}
                        </FormField>
                    </div>
                );

            case 2:
                return (
                    <div className="space-y-6 animate-fadeIn">
                        {/* Photo Upload avec background complet - LARGEUR COMPLÈTE */}
                        <div className="w-full p-6 bg-gradient-to-br from-blue-50 to-indigo-50 rounded-xl border-2 border-blue-200 shadow-md">
                            <div className="flex flex-col items-center gap-3">
                                <h3 className="text-sm font-bold text-gray-800">
                                    Photo de profil
                                </h3>
                                <div className="relative">
                                    <div className="w-20 h-20 rounded-full bg-white overflow-hidden border-3 border-blue-400 shadow-lg ring-3 ring-blue-100">
                                        {responsable.photoPreview ? (
                                            <img
                                                src={responsable.photoPreview}
                                                alt="profil"
                                                className="w-full h-full object-cover"
                                            />
                                        ) : (
                                            <div className="w-full h-full bg-gradient-to-br from-gray-100 to-gray-200 flex items-center justify-center">
                                                <User className="w-10 h-10 text-gray-400" />
                                            </div>
                                        )}
                                    </div>
                                </div>
                                <input
                                    type="file"
                                    accept="image/jpeg,image/png,image/jpg,image/gif,image/webp"
                                    onChange={(e) =>
                                        handlePhotoChange(e, "responsable")
                                    }
                                    className="file:py-1 file:px-3 file:rounded file:bg-blue-600 file:text-white file:cursor-pointer file:font-semibold file:border-0 file:hover:bg-blue-700 file:transition-colors file:text-xs"
                                />
                                <p className="text-xs text-gray-600 text-center">
                                    JPEG, PNG, JPG (max 5MB)
                                </p>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <FormField label="Nom" icon={User} required>
                                <input
                                    ref={respNameRef}
                                    className="w-full h-12 border border-gray-300 rounded-lg px-4 outline-none uppercase"
                                    value={responsable.nom}
                                    onChange={(e) =>
                                        setResponsable({
                                            ...responsable,
                                            nom: formatName(e.target.value),
                                        })
                                    }
                                    placeholder="ex: DUPONT"
                                />
                                {errors["responsable.nom"] && (
                                    <p className="text-red-500 text-xs mt-1">
                                        {errors["responsable.nom"]}
                                    </p>
                                )}
                            </FormField>
                            <FormField label="Prénom" icon={User} required>
                                <input
                                    ref={respPrenomRef}
                                    className="w-full h-12 border border-gray-300 rounded-lg px-4 outline-none capitalize"
                                    value={responsable.prenom}
                                    onChange={(e) =>
                                        setResponsable({
                                            ...responsable,
                                            prenom: formatPrenom(
                                                e.target.value,
                                            ),
                                        })
                                    }
                                    placeholder="ex: Jean"
                                />
                                {errors["responsable.prenom"] && (
                                    <p className="text-red-500 text-xs mt-1">
                                        {errors["responsable.prenom"]}
                                    </p>
                                )}
                            </FormField>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <FormField label="Email" icon={Mail} required>
                                <input
                                    ref={respEmailRef}
                                    type="email"
                                    className="w-full h-12 border border-gray-300 rounded-lg px-4 outline-none"
                                    value={responsable.email}
                                    onChange={(e) =>
                                        setResponsable({
                                            ...responsable,
                                            email: e.target.value,
                                        })
                                    }
                                    placeholder="ex: jean@email.com"
                                />
                                {getFieldError("responsable.email") && (
                                    <p className="text-red-500 text-xs mt-1">
                                        {getFieldError("responsable.email")}
                                    </p>
                                )}
                            </FormField>
                            <FormField
                                label="Date de naissance"
                                icon={Calendar}
                                required
                            >
                                <input
                                    ref={respDateNaissanceRef}
                                    type="date"
                                    max={new Date().toISOString().split('T')[0]}
                                    className="w-full h-12 border border-gray-300 rounded-lg px-4 outline-none"
                                    value={responsable.dateNaissance}
                                    onChange={(e) =>
                                        setResponsable({
                                            ...responsable,
                                            dateNaissance: e.target.value,
                                        })
                                    }
                                />
                            </FormField>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <FormField
                                label="Téléphone 1"
                                icon={Phone}
                                required
                            >
                                <div className="flex">
                                    <span className="bg-gray-100 border border-gray-300 border-r-0 rounded-l-lg px-3 flex items-center text-gray-600">
                                        +225
                                    </span>
                                    <input
                                        type="tel"
                                        className="flex-1 h-12 border border-gray-300 rounded-r-lg px-4 outline-none"
                                        placeholder="ex: 0102030405"
                                        maxLength="10"
                                        value={responsable.tel}
                                        onChange={(e) =>
                                            setResponsable({
                                                ...responsable,
                                                tel: formatPhoneNumber(
                                                    e.target.value,
                                                ),
                                            })
                                        }
                                    />
                                </div>
                                {errors["responsable.tel"] && (
                                    <p className="text-red-500 text-xs mt-1">
                                        {errors["responsable.tel"]}
                                    </p>
                                )}
                            </FormField>
                            <FormField label="Téléphone 2" icon={Phone}>
                                <div className="flex">
                                    <span className="bg-gray-100 border border-gray-300 border-r-0 rounded-l-lg px-3 flex items-center text-gray-600">
                                        +225
                                    </span>
                                    <input
                                        type="tel"
                                        className="flex-1 h-12 border border-gray-300 rounded-r-lg px-4 outline-none"
                                        placeholder="ex: 0606070809 (optionnel)"
                                        maxLength="10"
                                        value={responsable.telephone2}
                                        onChange={(e) =>
                                            setResponsable({
                                                ...responsable,
                                                telephone2: formatPhoneNumber(
                                                    e.target.value,
                                                ),
                                            })
                                        }
                                    />
                                </div>
                            </FormField>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <FormField label="Genre" icon={Users} required>
                                <Select2Single
                                    id="responsable_genre"
                                    name="responsable_genre"
                                    options={GENDER_OPTIONS}
                                    value={responsable.genre}
                                    onChange={(e) => {
                                        const newGenre = e.target.value;
                                        // Filtrer les relations selon le genre
                                        const filtered = getRelationsByGender(newGenre);
                                        setFilteredRelationsResponsable(filtered);
                                        // Si la relation actuelle n'est plus compatible, la réinitialiser
                                        const currentRelation = responsable.relation;
                                        const isCompatible = filtered.some(opt => opt.value === currentRelation);
                                        setResponsable({
                                            ...responsable,
                                            genre: newGenre,
                                            relation: isCompatible ? currentRelation : "",
                                        });
                                    }}
                                    placeholder="Sélectionner..."
                                    hasError={Boolean(errors["responsable.genre"])}
                                />
                            </FormField>
                            <FormField
                                label="Lien de parenté"
                                icon={Users}
                                required
                                hint="Relation avec la famille (dépend du genre sélectionné)"
                            >
                                <Select2Single
                                    id="responsable_relation"
                                    name="responsable_relation"
                                    options={filteredRelationsResponsable.length > 0 ? filteredRelationsResponsable : RELATION_OPTIONS}
                                    value={responsable.relation}
                                    onChange={(e) =>
                                        setResponsable({
                                            ...responsable,
                                            relation: e.target.value,
                                        })
                                    }
                                    placeholder={responsable.genre ? "Sélectionner un lien de parenté" : "Sélectionnez d'abord le genre"}
                                    hasError={Boolean(errors["responsable.relation"])}
                                    disabled={!responsable.genre}
                                />
                                {!responsable.genre && (
                                    <p className="text-amber-600 text-xs mt-1">
                                        Veuillez d'abord sélectionner le genre pour activer ce champ.
                                    </p>
                                )}
                            </FormField>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <FormField
                                label="Statut d'emploi"
                                icon={Briefcase}
                                required
                            >
                                <Select2Single
                                    id="responsable_employment_status"
                                    name="responsable_employment_status"
                                    options={EMPLOYMENT_STATUS_OPTIONS}
                                    value={responsable.employment_status || ""}
                                    onChange={(e) =>
                                        setResponsable({
                                            ...responsable,
                                            employment_status: e.target.value,
                                            profession: "",
                                            niveau_etude: "",
                                        })
                                    }
                                    placeholder="Sélectionner un statut"
                                    hasError={Boolean(errors["responsable.employment_status"])}
                                />
                                {getFieldError(
                                    "responsable.employment_status",
                                ) && (
                                    <p className="text-red-500 text-xs mt-1">
                                        {getFieldError(
                                            "responsable.employment_status",
                                        )}
                                    </p>
                                )}
                            </FormField>
                            <FormField
                                label="Fonction dans l'église"
                                icon={Users}
                                hint="Cliquez pour sélectionner"
                            >
                                <Select2Fonction
                                    value={Array.from(
                                        selectedRolesResponsable,
                                    ).filter(Boolean)}
                                    onChange={(e) => {
                                        if (!e.target.value) return;
                                        setSelectedRolesResponsable(
                                            e.target.value,
                                        );
                                    }}
                                    options={churchRoles}
                                    placeholder="Sélectionner des fonctions..."
                                    excludedFunctions={[
                                        "Marqueur de présence",
                                        "Bureau des conducteurs",
                                    ]}
                                />
                            </FormField>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                            {responsable.employment_status === "TRAVAILLEUR" && (
                            <FormField
                                label="Profession"
                                icon={Briefcase}
                                hint="ex: Infirmier, Comptable"
                                required
                            >
                                <input
                                    ref={respProfessionRef}
                                    className="w-full h-12 border border-gray-300 rounded-lg px-4 outline-none"
                                    value={responsable.profession}
                                    onChange={(e) =>
                                        setResponsable({
                                            ...responsable,
                                            profession: e.target.value,
                                        })
                                    }
                                    placeholder="ex: Enseignant, Commerçant"
                                />
                                {getFieldError("responsable.profession") && (
                                    <p className="text-red-500 text-xs mt-1">
                                        {getFieldError("responsable.profession")}
                                    </p>
                                )}
                            </FormField>
                            )}
                            {responsable.employment_status === "ETUDIANT" && (
                            <FormField
                                label="Niveau d'étude"
                                icon={Briefcase}
                                required
                            >
                                <Select2Single
                                    name="responsable_niveau_etude"
                                    value={responsable.niveau_etude || ""}
                                    onChange={(e) =>
                                        setResponsable({
                                            ...responsable,
                                            niveau_etude: e.target.value,
                                        })
                                    }
                                    options={[
                                        { value: "Primaire", label: "Primaire" },
                                        { value: "Secondaire", label: "Secondaire" },
                                        { value: "Lycée", label: "Lycée" },
                                        { value: "BTS/DUT", label: "BTS / DUT" },
                                        { value: "Licence", label: "Licence" },
                                        { value: "Master", label: "Master" },
                                        { value: "Doctorat", label: "Doctorat" },
                                    ]}
                                    placeholder="Sélectionner..."
                                />
                                {getFieldError("responsable.niveau_etude") && (
                                    <p className="text-red-500 text-xs mt-1">
                                        {getFieldError("responsable.niveau_etude")}
                                    </p>
                                )}
                            </FormField>
                            )}
                            <FormField
                                label="Statut Marital"
                                icon={Heart}
                                required
                            >
                                <Select2Single
                                    id="responsable_statut_marital"
                                    name="responsable_statut_marital"
                                    options={RESPONSABLE_MARITAL_STATUS_OPTIONS}
                                    value={responsable.statutMarital}
                                    onChange={(e) =>
                                        setResponsable({
                                            ...responsable,
                                            statutMarital: e.target.value,
                                        })
                                    }
                                    placeholder="Sélectionner..."
                                    hasError={Boolean(errors["responsable.statutMarital"])}
                                />
                            </FormField>
                        </div>

                        {responsable.statutMarital === "marie" && (
                            <div className="space-y-4">
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <FormField
                                        label="Date du mariage civil"
                                        icon={Calendar}
                                        required
                                    >
                                        <input
                                            type="date"
                                            max={new Date().toISOString().split('T')[0]}
                                            className="w-full h-10 border border-gray-300 rounded-lg px-3 outline-none focus:border-blue-500"
                                            value={responsable.dateMariage}
                                            onChange={(e) =>
                                                setResponsable({
                                                    ...responsable,
                                                    dateMariage: e.target.value,
                                                })
                                            }
                                        />
                                    </FormField>
                                    <FormField
                                        label="Lieu du mariage civil"
                                        icon={Building}
                                        required
                                    >
                                        <input
                                            className="w-full h-10 border border-gray-300 rounded-lg px-3 outline-none focus:border-blue-500"
                                            value={responsable.lieuMariage}
                                            onChange={(e) =>
                                                setResponsable({
                                                    ...responsable,
                                                    lieuMariage: e.target.value,
                                                })
                                            }
                                            placeholder="ex: Mairie d'Abidjan"
                                        />
                                    </FormField>
                                </div>
                            </div>
                        )}
                        {responsable.statutMarital === "divorce" && (
                            <div className="space-y-4">
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <FormField
                                        label="Date du divorce"
                                        icon={Calendar}
                                        required
                                    >
                                        <input
                                            type="date"
                                            max={new Date().toISOString().split('T')[0]}
                                            className="w-full h-10 border border-gray-300 rounded-lg px-3 outline-none"
                                            value={responsable.dateDivorce}
                                            onChange={(e) =>
                                                setResponsable({
                                                    ...responsable,
                                                    dateDivorce: e.target.value,
                                                })
                                            }
                                        />
                                    </FormField>
                                    <FormField
                                        label="Lieu du divorce"
                                        icon={Building}
                                    >
                                        <input
                                            className="w-full h-10 border border-gray-300 rounded-lg px-3 outline-none"
                                            value={responsable.lieuDivorce}
                                            onChange={(e) =>
                                                setResponsable({
                                                    ...responsable,
                                                    lieuDivorce: e.target.value,
                                                })
                                            }
                                            placeholder="ex: Tribunal"
                                        />
                                    </FormField>
                                </div>
                            </div>
                        )}
                        {responsable.statutMarital === "veuf" && (
                            <div className="space-y-4">
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <FormField
                                        label="Date du décès du conjoint"
                                        icon={Calendar}
                                        required
                                    >
                                        <input
                                            type="date"
                                            max={new Date().toISOString().split('T')[0]}
                                            className="w-full h-10 border border-gray-300 rounded-lg px-3 outline-none"
                                            value={responsable.dateDeces}
                                            onChange={(e) =>
                                                setResponsable({
                                                    ...responsable,
                                                    dateDeces: e.target.value,
                                                })
                                            }
                                        />
                                    </FormField>
                                    <FormField
                                        label="Lieu du décès"
                                        icon={Building}
                                    >
                                        <input
                                            className="w-full h-10 border border-gray-300 rounded-lg px-3 outline-none"
                                            value={responsable.lieuDeces}
                                            onChange={(e) =>
                                                setResponsable({
                                                    ...responsable,
                                                    lieuDeces: e.target.value,
                                                })
                                            }
                                            placeholder="ex: Hôpital"
                                        />
                                    </FormField>
                                </div>
                            </div>
                        )}

                        {/* Champs Religieux - Section Complète */}
                        <div className="border-t pt-6 mt-6">
                            <h3 className="text-sm font-bold text-gray-800 mb-4 flex items-center gap-2">
                                <Heart className="w-5 h-5 text-blue-600" />
                                Informations Religieuses
                            </h3>

                            {/* Baptême */}
                            <div className="space-y-3 mb-4">
                                <label className="flex items-center gap-3 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={responsable.baptise}
                                        onChange={(e) =>
                                            setResponsable({
                                                ...responsable,
                                                baptise: e.target.checked,
                                                dateBapteme: e.target.checked
                                                    ? responsable.dateBapteme
                                                    : "",
                                                lieuBapteme: e.target.checked
                                                    ? responsable.lieuBapteme
                                                    : "",
                                            })
                                        }
                                        className="w-5 h-5 rounded border-gray-300 text-blue-600"
                                    />
                                    <span className="text-sm font-semibold text-gray-700">
                                        Baptisé(e)
                                    </span>
                                </label>
                                {responsable.baptise === true && (
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-3 ml-8 mt-3">
                                        <FormField label="Date du baptême">
                                            <input
                                                type="date"
                                                max={new Date().toISOString().split('T')[0]}
                                                className="w-full h-10 border border-gray-300 rounded px-2 bg-white"
                                                value={responsable.dateBapteme}
                                                onChange={(e) =>
                                                    setResponsable({
                                                        ...responsable,
                                                        dateBapteme:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </FormField>
                                        <FormField label="Lieu du baptême">
                                            <input
                                                type="text"
                                                className="w-full h-10 border border-gray-300 rounded px-2"
                                                value={responsable.lieuBapteme}
                                                onChange={(e) =>
                                                    setResponsable({
                                                        ...responsable,
                                                        lieuBapteme:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </FormField>
                                    </div>
                                )}
                            </div>

                            {/* Première Communion */}
                            <div className="space-y-3 mb-4">
                                <label className="flex items-center gap-3 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={responsable.premiereCommunion}
                                        onChange={(e) =>
                                            setResponsable({
                                                ...responsable,
                                                premiereCommunion:
                                                    e.target.checked,
                                                datePremiereCommunion: e.target
                                                    .checked
                                                    ? responsable.datePremiereCommunion
                                                    : "",
                                                lieuPremiereCommunion: e.target
                                                    .checked
                                                    ? responsable.lieuPremiereCommunion
                                                    : "",
                                            })
                                        }
                                        className="w-5 h-5 rounded border-gray-300 text-purple-600"
                                    />
                                    <span className="text-sm font-semibold text-gray-700">
                                        Première Communion
                                    </span>
                                </label>
                                {responsable.premiereCommunion === true && (
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-3 ml-8 mt-3">
                                        <FormField label="Date de la première communion">
                                            <input
                                                type="date"
                                                max={new Date().toISOString().split('T')[0]}
                                                className="w-full h-10 border border-gray-300 rounded px-2 bg-white"
                                                value={
                                                    responsable.datePremiereCommunion
                                                }
                                                onChange={(e) =>
                                                    setResponsable({
                                                        ...responsable,
                                                        datePremiereCommunion:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </FormField>
                                        <FormField label="Lieu de la première communion">
                                            <input
                                                type="text"
                                                className="w-full h-10 border border-gray-300 rounded px-2"
                                                value={
                                                    responsable.lieuPremiereCommunion
                                                }
                                                onChange={(e) =>
                                                    setResponsable({
                                                        ...responsable,
                                                        lieuPremiereCommunion:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </FormField>
                                    </div>
                                )}
                            </div>

                            {/* Mariage Religieux */}
                            <div className="space-y-3">
                                <label className="flex items-center gap-3 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={
                                            responsable.marieReligieusement
                                        }
                                        onChange={(e) =>
                                            setResponsable({
                                                ...responsable,
                                                marieReligieusement:
                                                    e.target.checked,
                                                dateMariageReligieux: e.target
                                                    .checked
                                                    ? responsable.dateMariageReligieux
                                                    : "",
                                                lieuMariageReligieux: e.target
                                                    .checked
                                                    ? responsable.lieuMariageReligieux
                                                    : "",
                                            })
                                        }
                                        className="w-5 h-5 rounded border-gray-300 text-pink-600"
                                    />
                                    <span className="text-sm font-semibold text-gray-700">
                                        Marié(e) religieusement
                                    </span>
                                </label>
                                {responsable.marieReligieusement === true && (
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-3 ml-8 mt-3">
                                        <FormField label="Date du mariage religieux">
                                            <input
                                                type="date"
                                                max={new Date().toISOString().split('T')[0]}
                                                className="w-full h-10 border border-gray-300 rounded px-2 bg-white"
                                                value={
                                                    responsable.dateMariageReligieux
                                                }
                                                onChange={(e) =>
                                                    setResponsable({
                                                        ...responsable,
                                                        dateMariageReligieux:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </FormField>
                                        <FormField label="Lieu du mariage religieux">
                                            <input
                                                type="text"
                                                className="w-full h-10 border border-gray-300 rounded px-2"
                                                value={
                                                    responsable.lieuMariageReligieux
                                                }
                                                onChange={(e) =>
                                                    setResponsable({
                                                        ...responsable,
                                                        lieuMariageReligieux:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </FormField>
                                    </div>
                                )}
                            </div>
                        </div>
                    </div>
                );

            case 3:
                // Étape conditionnelle: question "Ajouter des membres?"
                if (hasMembersToAdd === null || hasMembersToAdd === false) {
                    return (
                        <div className="space-y-6 animate-fadeIn">
                            <div className="text-center space-y-6">
                                <div className="inline-flex items-center justify-center w-20 h-20 bg-blue-100 rounded-full">
                                    <Users className="w-10 h-10 text-blue-600" />
                                </div>
                                <h3 className="text-2xl font-bold text-gray-800">
                                    Voulez-vous ajouter des membres à la
                                    famille?
                                </h3>
                                <p className="text-gray-600">
                                    Vous pouvez ajouter des enfants, conjoints,
                                    parents ou autres membres de la famille.
                                </p>

                                <div className="flex gap-4 justify-center pt-4">
                                    <button
                                        type="button"
                                        onClick={() =>
                                            _setHasMembersToAdd(false)
                                        }
                                        className={
                                            hasMembersToAdd === false
                                                ? "px-8 py-3 rounded-lg bg-red-500 text-white font-semibold shadow-lg ring-2 ring-red-300 transition-all"
                                                : "px-8 py-3 rounded-lg bg-gray-200 text-gray-700 font-semibold hover:bg-gray-300 transition-all"
                                        }
                                    >
                                        Non, pas pour le moment
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => _setHasMembersToAdd(true)}
                                        className={
                                            hasMembersToAdd === true
                                                ? `${STYLES.button.primary} shadow-lg ring-2 ring-blue-300`
                                                : STYLES.button.primary
                                        }
                                    >
                                        Oui, ajouter des membres
                                    </button>
                                </div>
                            </div>
                        </div>
                    );
                }

                // Si l'utilisateur a choisi d'ajouter des membres, afficher le formulaire
                if (hasMembersToAdd === true) {
                    return (
                        <div className="space-y-6 animate-fadeIn">
                            <h3 className="text-lg font-semibold text-gray-800 mb-4">
                                Ajouter les membres de la famille
                            </h3>

                            {errors["membres"] && (
                                <div className="p-4 bg-red-50 border border-red-200 rounded-lg text-red-700 text-sm">
                                    {errors["membres"]}
                                </div>
                            )}

                            {/* Form to add new member */}
                            <div
                                className="p-6 bg-white rounded-xl border border-gray-200 shadow-sm space-y-6"
                                data-member-form
                            >
                                {/* Photo Upload avec background complet - LARGEUR COMPLÈTE */}
                                <div className="w-full p-6 bg-gradient-to-br from-blue-50 to-indigo-50 rounded-xl border-2 border-blue-200 shadow-md">
                                    <div className="flex flex-col items-center gap-3">
                                        <h3 className="text-sm font-bold text-gray-800">
                                            Photo du membre
                                        </h3>
                                        <div className="relative">
                                            <div className="w-20 h-20 rounded-full bg-white overflow-hidden border-3 border-blue-400 shadow-lg ring-3 ring-blue-100">
                                                {membreTemp.photoPreview ? (
                                                    <img
                                                        src={
                                                            membreTemp.photoPreview
                                                        }
                                                        alt="profil"
                                                        className="w-full h-full object-cover"
                                                    />
                                                ) : (
                                                    <div className="w-full h-full bg-gradient-to-br from-gray-100 to-gray-200 flex items-center justify-center">
                                                        <Users className="w-10 h-10 text-gray-400" />
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                        <input
                                            type="file"
                                            accept="image/jpeg,image/png,image/jpg,image/gif,image/webp"
                                            onChange={(e) =>
                                                handlePhotoChange(e, "membre")
                                            }
                                            className="file:py-1 file:px-3 file:rounded file:bg-blue-600 file:text-white file:cursor-pointer file:font-semibold file:border-0 file:hover:bg-blue-700 file:transition-colors file:text-xs"
                                        />
                                        <p className="text-xs text-gray-600 text-center">
                                            JPEG, PNG, JPG (max 5MB)
                                        </p>
                                    </div>
                                </div>

                                {/* Identité: Nom, Prénom, Genre */}
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <FormField label="Nom" icon={User} required>
                                        <input
                                            ref={membreNomRef}
                                            className={`${STYLES.input} uppercase`}
                                            value={membreTemp.nom}
                                            onChange={(e) =>
                                                setMembreTemp({
                                                    ...membreTemp,
                                                    nom: e.target.value,
                                                })
                                            }
                                            placeholder="Nom de famille"
                                        />
                                        {errors["membre.nom"] && (
                                            <p className="text-red-500 text-xs mt-1">
                                                {errors["membre.nom"]}
                                            </p>
                                        )}
                                    </FormField>
                                    <FormField
                                        label="Prénom"
                                        icon={User}
                                        required
                                    >
                                        <input
                                            ref={membrePrenomRef}
                                            className={`${STYLES.input} capitalize`}
                                            value={membreTemp.prenom}
                                            onChange={(e) =>
                                                setMembreTemp({
                                                    ...membreTemp,
                                                    prenom: formatPrenom(
                                                        e.target.value,
                                                    ),
                                                })
                                            }
                                            placeholder="Prénom"
                                        />
                                        {errors["membre.prenom"] && (
                                            <p className="text-red-500 text-xs mt-1">
                                                {errors["membre.prenom"]}
                                            </p>
                                        )}
                                    </FormField>
                                </div>

                                {/* Genre et Date de naissance */}
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <FormField
                                        label="Genre"
                                        icon={Users}
                                        required
                                    >
                                        <Select2Single
                                            id="membre_genre"
                                            name="membre_genre"
                                            options={GENDER_OPTIONS}
                                            value={membreTemp.genre}
                                            onChange={(e) => {
                                                const newGenre = e.target.value;
                                                // Filtrer les relations selon le genre
                                                const filtered = getRelationsByGender(newGenre);
                                                setFilteredRelationsMembres(filtered);
                                                // Si la relation actuelle n'est plus compatible, la réinitialiser
                                                const currentRelation = membreTemp.relation;
                                                const isCompatible = filtered.some(opt => opt.value === currentRelation);
                                                setMembreTemp({
                                                    ...membreTemp,
                                                    genre: newGenre,
                                                    relation: isCompatible ? currentRelation : "",
                                                });
                                            }}
                                            placeholder="Sélectionner..."
                                            hasError={Boolean(errors["membre.genre"])}
                                        />
                                        {errors["membre.genre"] && (
                                            <p className="text-red-500 text-xs mt-1">
                                                {errors["membre.genre"]}
                                            </p>
                                        )}
                                    </FormField>
                                    <FormField
                                        label="Date de naissance"
                                        icon={Calendar}
                                        required
                                    >
                                        <input
                                            ref={membreDateNaissanceRef}
                                            type="date"
                                            max={new Date().toISOString().split('T')[0]}
                                            className={STYLES.input}
                                            value={membreTemp.dateNaissance}
                                            onChange={(e) =>
                                                setMembreTemp({
                                                    ...membreTemp,
                                                    dateNaissance:
                                                        e.target.value,
                                                })
                                            }
                                        />
                                        {errors["membre.dateNaissance"] && (
                                            <p className="text-red-500 text-xs mt-1">
                                                {errors["membre.dateNaissance"]}
                                            </p>
                                        )}
                                    </FormField>
                                </div>

                                {/* Email et Téléphone */}
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <FormField label="Email" icon={Mail}>
                                        <input
                                            type="email"
                                            className={STYLES.input}
                                            value={membreTemp.email}
                                            onChange={(e) =>
                                                setMembreTemp({
                                                    ...membreTemp,
                                                    email: e.target.value,
                                                })
                                            }
                                            placeholder="ex: jean.dupont@email.com"
                                        />
                                        {errors["membre.email"] && (
                                            <p className="text-red-500 text-xs mt-1">
                                                {errors["membre.email"]}
                                            </p>
                                        )}
                                    </FormField>
                                    <FormField
                                        label="Téléphone"
                                        icon={Phone}
                                        hint="Ex: 0102030405 (optionnel)"
                                    >
                                        <div className="flex">
                                            <span className="bg-gray-100 border border-gray-300 border-r-0 rounded-l-lg px-3 flex items-center text-gray-600">
                                                +225
                                            </span>
                                            <input
                                                type="tel"
                                                className="flex-1 h-12 border border-gray-300 rounded-r-lg px-4 outline-none"
                                                value={membreTemp.telephone}
                                                onChange={(e) =>
                                                    setMembreTemp({
                                                        ...membreTemp,
                                                        telephone:
                                                            e.target.value,
                                                    })
                                                }
                                                placeholder="ex: 0102030405"
                                                maxLength="10"
                                            />
                                        </div>
                                        {errors["membre.telephone"] && (
                                            <p className="text-red-500 text-xs mt-1">
                                                {errors["membre.telephone"]}
                                            </p>
                                        )}
                                    </FormField>
                                </div>
                                {/* Fonction dans l'église et vide */}
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <FormField
                                        label="Fonction dans l'église"
                                        icon={Users}
                                        hint="Sélectionnez une fonction"
                                    >
                                        <Select2Fonction
                                            value={Array.from(
                                                selectedMembresRoles,
                                            )}
                                            onChange={(e) => {
                                                // e.target.value est un array d'IDs
                                                const newSet = new Set(
                                                    e.target.value,
                                                );
                                                setSelectedMembresRoles(newSet);
                                                setMembreTemp({
                                                    ...membreTemp,
                                                    fonction_ids: e.target.value,
                                                });
                                            }}
                                            options={churchRoles}
                                            placeholder="Sélectionner des fonctions..."
                                            excludedFunctions={[
                                                "Marqueur de présence",
                                                "Bureau des conducteurs",
                                            ]}
                                        />
                                    </FormField>
                                    <FormField
                                        label="Statut d'emploi"
                                        icon={Briefcase}
                                        required
                                    >
                                        <Select2Single
                                            id="membre_employment_status"
                                            name="membre_employment_status"
                                            options={EMPLOYMENT_STATUS_OPTIONS}
                                            value={
                                                membreTemp.employment_status ||
                                                ""
                                            }
                                            onChange={(e) =>
                                                setMembreTemp({
                                                    ...membreTemp,
                                                    employment_status: e.target.value,
                                                    profession: "",
                                                    niveau_etude: "",
                                                })
                                            }
                                            placeholder="Sélectionner un statut"
                                            hasError={Boolean(
                                                getFieldError(
                                                    "membre.employment_status",
                                                ),
                                            )}
                                        />
                                        {getFieldError(
                                            "membre.employment_status",
                                        ) && (
                                            <p className="text-red-500 text-xs mt-1">
                                                {getFieldError(
                                                    "membre.employment_status",
                                                )}
                                            </p>
                                        )}
                                    </FormField>
                                </div>

                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    {membreTemp.employment_status === "TRAVAILLEUR" && (
                                    <FormField
                                        label="Profession"
                                        icon={Briefcase}
                                        required
                                    >
                                        <input
                                            ref={membreProfessionRef}
                                            className={STYLES.input}
                                            value={membreTemp.profession}
                                            onChange={(e) =>
                                                setMembreTemp({
                                                    ...membreTemp,
                                                    profession: e.target.value,
                                                })
                                            }
                                            placeholder="Ex: Enseignant, Infirmier..."
                                        />
                                        {getFieldError("membre.profession") && (
                                            <p className="text-red-500 text-xs mt-1">
                                                {getFieldError(
                                                    "membre.profession",
                                                )}
                                            </p>
                                        )}
                                    </FormField>
                                    )}
                                    {membreTemp.employment_status === "ETUDIANT" && (
                                    <FormField
                                        label="Niveau d'étude"
                                        icon={Briefcase}
                                        required
                                    >
                                        <Select2Single
                                            name="membre_niveau_etude"
                                            value={membreTemp.niveau_etude || ""}
                                            onChange={(e) =>
                                                setMembreTemp({
                                                    ...membreTemp,
                                                    niveau_etude: e.target.value,
                                                })
                                            }
                                            options={[
                                                { value: "Primaire", label: "Primaire" },
                                                { value: "Secondaire", label: "Secondaire" },
                                                { value: "Lycée", label: "Lycée" },
                                                { value: "BTS/DUT", label: "BTS / DUT" },
                                                { value: "Licence", label: "Licence" },
                                                { value: "Master", label: "Master" },
                                                { value: "Doctorat", label: "Doctorat" },
                                            ]}
                                            placeholder="Sélectionner..."
                                        />
                                        {getFieldError("membre.niveau_etude") && (
                                            <p className="text-red-500 text-xs mt-1">
                                                {getFieldError("membre.niveau_etude")}
                                            </p>
                                        )}
                                    </FormField>
                                    )}
                                    <FormField
                                        label="Lien de parenté"
                                        icon={Users}
                                        required
                                        hint="Relation avec le responsable (dépend du genre sélectionné)"
                                    >
                                        <Select2Single
                                            id="membre_relation"
                                            name="membre_relation"
                                            options={filteredRelationsMembres.length > 0 ? filteredRelationsMembres : RELATION_OPTIONS}
                                            value={membreTemp.relation}
                                            onChange={(e) =>
                                                setMembreTemp({
                                                    ...membreTemp,
                                                    relation: e.target.value,
                                                })
                                            }
                                            placeholder={membreTemp.genre ? "Sélectionner un lien de parenté" : "Sélectionnez d'abord le genre"}
                                            hasError={Boolean(errors["membre.relation"])}
                                            disabled={!membreTemp.genre}
                                        />
                                        {!membreTemp.genre && (
                                            <p className="text-amber-600 text-xs mt-1">
                                                Veuillez d'abord sélectionner le genre pour activer ce champ.
                                            </p>
                                        )}
                                        {errors["membre.relation"] && (
                                            <p className="text-red-500 text-xs mt-1">
                                                {errors["membre.relation"]}
                                            </p>
                                        )}
                                    </FormField>
                                </div>

                                <div className="grid grid-cols-1 md:grid-cols-1 gap-4">
                                    <FormField
                                        label="Statut marital"
                                        icon={Heart}
                                        required
                                    >
                                        <Select2Single
                                            id="membre_statut_marital"
                                            name="membre_statut_marital"
                                            options={MARITAL_STATUS_OPTIONS}
                                            value={membreTemp.statutMarital}
                                            onChange={(e) =>
                                                setMembreTemp({
                                                    ...membreTemp,
                                                    statutMarital:
                                                        e.target.value,
                                                })
                                            }
                                            placeholder="Sélectionner..."
                                            hasError={Boolean(errors["membre.statutMarital"])}
                                        />
                                        {errors["membre.statutMarital"] && (
                                            <p className="text-red-500 text-xs mt-1">
                                                {errors["membre.statutMarital"]}
                                            </p>
                                        )}
                                    </FormField>
                                </div>

                                {membreTemp.statutMarital === "marie" && (
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 p-4 bg-white rounded-lg border border-gray-200">
                                        <FormField
                                            label="Date du mariage"
                                            icon={Calendar}
                                            required
                                        >
                                            <input
                                                type="date"
                                                max={new Date().toISOString().split('T')[0]}
                                                className={STYLES.input}
                                                value={membreTemp.dateMariage}
                                                onChange={(e) =>
                                                    setMembreTemp({
                                                        ...membreTemp,
                                                        dateMariage:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                            {errors["membre.dateMariage"] && (
                                                <p className="text-red-500 text-xs mt-1">
                                                    {
                                                        errors[
                                                            "membre.dateMariage"
                                                        ]
                                                    }
                                                </p>
                                            )}
                                        </FormField>
                                        <FormField
                                            label="Lieu du mariage"
                                            icon={Building}
                                            required
                                        >
                                            <input
                                                className={STYLES.input}
                                                value={membreTemp.lieuMariage}
                                                onChange={(e) =>
                                                    setMembreTemp({
                                                        ...membreTemp,
                                                        lieuMariage:
                                                            e.target.value,
                                                    })
                                                }
                                                placeholder="Ville, Pays..."
                                            />
                                            {errors["membre.lieuMariage"] && (
                                                <p className="text-red-500 text-xs mt-1">
                                                    {
                                                        errors[
                                                            "membre.lieuMariage"
                                                        ]
                                                    }
                                                </p>
                                            )}
                                        </FormField>
                                    </div>
                                )}

                                {membreTemp.statutMarital === "divorce" && (
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 p-4 bg-white rounded-lg border border-gray-200">
                                        <FormField
                                            label="Date du divorce"
                                            icon={Calendar}
                                            required
                                        >
                                            <input
                                                type="date"
                                                max={new Date().toISOString().split('T')[0]}
                                                className={STYLES.input}
                                                value={membreTemp.dateDivorce}
                                                onChange={(e) =>
                                                    setMembreTemp({
                                                        ...membreTemp,
                                                        dateDivorce:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                            {errors["membre.dateDivorce"] && (
                                                <p className="text-red-500 text-xs mt-1">
                                                    {
                                                        errors[
                                                            "membre.dateDivorce"
                                                        ]
                                                    }
                                                </p>
                                            )}
                                        </FormField>
                                        <FormField
                                            label="Lieu du divorce"
                                            icon={Building}
                                            required
                                        >
                                            <input
                                                className={STYLES.input}
                                                value={membreTemp.lieuDivorce}
                                                onChange={(e) =>
                                                    setMembreTemp({
                                                        ...membreTemp,
                                                        lieuDivorce:
                                                            e.target.value,
                                                    })
                                                }
                                                placeholder="Ville, Pays..."
                                            />
                                            {errors["membre.lieuDivorce"] && (
                                                <p className="text-red-500 text-xs mt-1">
                                                    {
                                                        errors[
                                                            "membre.lieuDivorce"
                                                        ]
                                                    }
                                                </p>
                                            )}
                                        </FormField>
                                    </div>
                                )}

                                {membreTemp.statutMarital === "veuf" && (
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 p-4 bg-white rounded-lg border border-gray-200">
                                        <FormField
                                            label="Date du décès"
                                            icon={Calendar}
                                            required
                                        >
                                            <input
                                                type="date"
                                                max={new Date().toISOString().split('T')[0]}
                                                className={STYLES.input}
                                                value={membreTemp.dateDeces}
                                                onChange={(e) =>
                                                    setMembreTemp({
                                                        ...membreTemp,
                                                        dateDeces:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                            {errors["membre.dateDeces"] && (
                                                <p className="text-red-500 text-xs mt-1">
                                                    {errors["membre.dateDeces"]}
                                                </p>
                                            )}
                                        </FormField>
                                        <FormField
                                            label="Lieu du décès"
                                            icon={Building}
                                            required
                                        >
                                            <input
                                                className={STYLES.input}
                                                value={membreTemp.lieuDeces}
                                                onChange={(e) =>
                                                    setMembreTemp({
                                                        ...membreTemp,
                                                        lieuDeces:
                                                            e.target.value,
                                                    })
                                                }
                                                placeholder="Ville, Pays..."
                                            />
                                            {errors["membre.lieuDeces"] && (
                                                <p className="text-red-500 text-xs mt-1">
                                                    {errors["membre.lieuDeces"]}
                                                </p>
                                            )}
                                        </FormField>
                                    </div>
                                )}

                                {membreTemp.statutMarital === "dot" && (
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 p-4 bg-white rounded-lg border border-gray-200">
                                        <FormField
                                            label="Date du dot"
                                            icon={Calendar}
                                            required
                                        >
                                            <input
                                                type="date"
                                                max={new Date().toISOString().split('T')[0]}
                                                className={STYLES.input}
                                                value={membreTemp.dote || ""}
                                                onChange={(e) =>
                                                    setMembreTemp({
                                                        ...membreTemp,
                                                        dote: e.target.value,
                                                    })
                                                }
                                            />
                                            {errors["membre.dote"] && (
                                                <p className="text-red-500 text-xs mt-1">
                                                    {errors["membre.dote"]}
                                                </p>
                                            )}
                                        </FormField>
                                        <FormField
                                            label="Lieu du dot"
                                            icon={Building}
                                            required
                                        >
                                            <input
                                                className={STYLES.input}
                                                value={
                                                    membreTemp.lieuDote || ""
                                                }
                                                onChange={(e) =>
                                                    setMembreTemp({
                                                        ...membreTemp,
                                                        lieuDote:
                                                            e.target.value,
                                                    })
                                                }
                                                placeholder="ex: Abidjan, Côte d'Ivoire"
                                            />
                                            {errors["membre.lieuDot"] && (
                                                <p className="text-red-500 text-xs mt-1">
                                                    {errors["membre.lieuDot"]}
                                                </p>
                                            )}
                                        </FormField>
                                    </div>
                                )}

                                {/* Informations Spirituelles */}
                                <div className="border-t pt-6 mt-6">
                                    <h3 className="text-sm font-bold text-gray-800 mb-4 flex items-center gap-2">
                                        <Heart className="w-5 h-5 text-blue-600" />
                                        Informations Religieuses
                                    </h3>

                                    {/* Baptism section */}
                                    <div className="space-y-3 mb-4">
                                        <div className="flex items-center gap-3 mb-4">
                                            <input
                                                type="checkbox"
                                                id="baptise"
                                                className="h-5 w-5 text-blue-600 rounded"
                                                checked={membreTemp.baptise}
                                                onChange={(e) =>
                                                    setMembreTemp({
                                                        ...membreTemp,
                                                        baptise:
                                                            e.target.checked,
                                                    })
                                                }
                                            />
                                            <label
                                                htmlFor="baptise"
                                                className="text-sm font-medium text-gray-700"
                                            >
                                                Cette personne est baptisée
                                            </label>
                                        </div>

                                        {membreTemp.baptise && (
                                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4 ml-8">
                                                <FormField label="Date de baptême">
                                                    <input
                                                        type="date"
                                                        max={new Date().toISOString().split('T')[0]}
                                                        className={STYLES.input}
                                                        value={
                                                            membreTemp.dateBapteme ||
                                                            ""
                                                        }
                                                        onChange={(e) =>
                                                            setMembreTemp({
                                                                ...membreTemp,
                                                                dateBapteme:
                                                                    e.target
                                                                        .value,
                                                            })
                                                        }
                                                    />
                                                </FormField>
                                                <FormField label="Lieu de baptême">
                                                    <input
                                                        className={STYLES.input}
                                                        value={
                                                            membreTemp.lieuBapteme ||
                                                            ""
                                                        }
                                                        onChange={(e) =>
                                                            setMembreTemp({
                                                                ...membreTemp,
                                                                lieuBapteme:
                                                                    e.target
                                                                        .value,
                                                            })
                                                        }
                                                        placeholder="Église, Ville..."
                                                    />
                                                </FormField>
                                            </div>
                                        )}
                                    </div>

                                    {/* Première Communion */}
                                    <div className="space-y-3 mb-4">
                                        <div className="flex items-center gap-3 mb-4">
                                            <input
                                                type="checkbox"
                                                id="premiereCommunion"
                                                className="h-5 w-5 text-purple-600 rounded"
                                                checked={
                                                    membreTemp.premiereCommunion
                                                }
                                                onChange={(e) =>
                                                    setMembreTemp({
                                                        ...membreTemp,
                                                        premiereCommunion:
                                                            e.target.checked,
                                                    })
                                                }
                                            />
                                            <label
                                                htmlFor="premiereCommunion"
                                                className="text-sm font-medium text-gray-700"
                                            >
                                                Cette personne a fait sa
                                                première communion
                                            </label>
                                        </div>

                                        {membreTemp.premiereCommunion && (
                                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4 ml-8">
                                                <FormField label="Date de première communion">
                                                    <input
                                                        type="date"
                                                        max={new Date().toISOString().split('T')[0]}
                                                        className={STYLES.input}
                                                        value={
                                                            membreTemp.datePremiereCommunion ||
                                                            ""
                                                        }
                                                        onChange={(e) =>
                                                            setMembreTemp({
                                                                ...membreTemp,
                                                                datePremiereCommunion:
                                                                    e.target
                                                                        .value,
                                                            })
                                                        }
                                                    />
                                                </FormField>
                                                <FormField label="Lieu de première communion">
                                                    <input
                                                        className={STYLES.input}
                                                        value={
                                                            membreTemp.lieuPremiereCommunion ||
                                                            ""
                                                        }
                                                        onChange={(e) =>
                                                            setMembreTemp({
                                                                ...membreTemp,
                                                                lieuPremiereCommunion:
                                                                    e.target
                                                                        .value,
                                                            })
                                                        }
                                                        placeholder="Église, Ville..."
                                                    />
                                                </FormField>
                                            </div>
                                        )}
                                    </div>

                                    {/* Mariage Religieux */}
                                    <div className="space-y-3">
                                        <div className="flex items-center gap-3 mb-4">
                                            <input
                                                type="checkbox"
                                                id="marieReligieusement"
                                                className="h-5 w-5 text-pink-600 rounded"
                                                checked={
                                                    membreTemp.marieReligieusement
                                                }
                                                onChange={(e) =>
                                                    setMembreTemp({
                                                        ...membreTemp,
                                                        marieReligieusement:
                                                            e.target.checked,
                                                    })
                                                }
                                            />
                                            <label
                                                htmlFor="marieReligieusement"
                                                className="text-sm font-medium text-gray-700"
                                            >
                                                Cette personne a été mariée
                                                religieusement
                                            </label>
                                        </div>

                                        {membreTemp.marieReligieusement && (
                                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4 ml-8">
                                                <FormField label="Date du mariage religieux">
                                                    <input
                                                        type="date"
                                                        max={new Date().toISOString().split('T')[0]}
                                                        className={STYLES.input}
                                                        value={
                                                            membreTemp.dateMariageReligieux ||
                                                            ""
                                                        }
                                                        onChange={(e) =>
                                                            setMembreTemp({
                                                                ...membreTemp,
                                                                dateMariageReligieux:
                                                                    e.target
                                                                        .value,
                                                            })
                                                        }
                                                    />
                                                </FormField>
                                                <FormField label="Lieu du mariage religieux">
                                                    <input
                                                        className={STYLES.input}
                                                        value={
                                                            membreTemp.lieuMariageReligieux ||
                                                            ""
                                                        }
                                                        onChange={(e) =>
                                                            setMembreTemp({
                                                                ...membreTemp,
                                                                lieuMariageReligieux:
                                                                    e.target
                                                                        .value,
                                                            })
                                                        }
                                                        placeholder="Église, Ville..."
                                                    />
                                                </FormField>
                                            </div>
                                        )}
                                    </div>
                                </div>

                                {/* Add button */}
                                <div className="flex gap-3">
                                    <button
                                        type="button"
                                        onClick={ajouterMembre}
                                        className={`flex-1 ${STYLES.button.primary}`}
                                    >
                                        Ajouter ce membre
                                    </button>
                                </div>
                            </div>

                            {/* List of added members */}
                            <div className="border-t pt-6">
                                <h4 className="text-lg font-semibold text-gray-800 mb-4">
                                    Membres ajoutés ({membres.length})
                                </h4>

                                {membres.length === 0 ? (
                                    <div className="text-center py-8 text-gray-400">
                                        <Users className="w-12 h-12 mx-auto mb-2 opacity-50" />
                                        <p>
                                            Aucun membre ajouté pour le moment
                                        </p>
                                    </div>
                                ) : (
                                    <div className="space-y-3">
                                        {membres.map((m, idx) => (
                                            <div
                                                key={idx}
                                                className="p-4 bg-gradient-to-r from-white to-blue-50 border border-blue-200 rounded-xl shadow-sm hover:shadow-lg transition-all duration-300"
                                            >
                                                <div className="flex items-start justify-between gap-4">
                                                    {/* Photo and Identity */}
                                                    <div className="flex items-start gap-4 flex-1">
                                                        <div
                                                            className={
                                                                STYLES.photoContainer
                                                            }
                                                        >
                                                            {m.photoPreview ? (
                                                                <img
                                                                    src={
                                                                        m.photoPreview
                                                                    }
                                                                    alt="photo"
                                                                    className="w-full h-full object-cover"
                                                                />
                                                            ) : (
                                                                <Users className="w-6 h-6 text-gray-400" />
                                                            )}
                                                        </div>
                                                        <div className="flex-1">
                                                            <div className="font-bold text-gray-800">
                                                                {m.prenom}{" "}
                                                                {m.nom}
                                                            </div>
                                                            <div className="text-sm text-gray-600 space-y-1 mt-2">
                                                                <div>
                                                                    <span className="font-medium">
                                                                        Relation:
                                                                    </span>{" "}
                                                                    {m.relation}{" "}
                                                                    •{" "}
                                                                    {m.genre ===
                                                                    "M"
                                                                        ? "Masculin"
                                                                        : "Féminin"}
                                                                </div>
                                                                <div>
                                                                    <span className="font-medium">
                                                                        Email:
                                                                    </span>{" "}
                                                                    {m.email}
                                                                </div>
                                                                {m.telephone && (
                                                                    <div>
                                                                        <span className="font-medium">
                                                                            Téléphone:
                                                                        </span>{" "}
                                                                        {
                                                                            m.telephone
                                                                        }
                                                                    </div>
                                                                )}
                                                                <div>
                                                                    <span className="font-medium">
                                                                        Né le:
                                                                    </span>{" "}
                                                                    {
                                                                        m.dateNaissance
                                                                    }
                                                                </div>
                                                                <div>
                                                                    <span className="font-medium">
                                                                        Statut:
                                                                    </span>{" "}
                                                                    {m.statutMarital ===
                                                                    "celibataire"
                                                                        ? "Célibataire"
                                                                        : m.statutMarital ===
                                                                            "marie"
                                                                          ? "Marié(e)"
                                                                          : m.statutMarital ===
                                                                              "divorce"
                                                                            ? "Divorcé(e)"
                                                                            : "Veuf(ve)"}
                                                                </div>
                                                                {m.statutMarital ===
                                                                    "marie" && (
                                                                    <div className="text-xs text-blue-600">
                                                                        Marié le{" "}
                                                                        {
                                                                            m.dateMariage
                                                                        }{" "}
                                                                        à{" "}
                                                                        {
                                                                            m.lieuMariage
                                                                        }
                                                                    </div>
                                                                )}
                                                                {m.statutMarital ===
                                                                    "divorce" && (
                                                                    <div className="text-xs text-orange-600">
                                                                        Divorcé
                                                                        le{" "}
                                                                        {
                                                                            m.dateDivorce
                                                                        }{" "}
                                                                        à{" "}
                                                                        {
                                                                            m.lieuDivorce
                                                                        }
                                                                    </div>
                                                                )}
                                                                {m.statutMarital ===
                                                                    "veuf" && (
                                                                    <div className="text-xs text-gray-600">
                                                                        Décédé
                                                                        le{" "}
                                                                        {
                                                                            m.dateDeces
                                                                        }{" "}
                                                                        à{" "}
                                                                        {
                                                                            m.lieuDeces
                                                                        }
                                                                    </div>
                                                                )}
                                                                {m.baptise && (
                                                                    <div className="text-xs text-indigo-600">
                                                                        Baptisé
                                                                        {m.dateBapteme &&
                                                                            ` le ${m.dateBapteme}`}
                                                                        {m.lieuBapteme &&
                                                                            ` à ${m.lieuBapteme}`}
                                                                    </div>
                                                                )}
                                                                {m.fonction && (
                                                                    <div className="text-xs text-blue-600">
                                                                        <span className="font-medium">
                                                                            Fonction:
                                                                        </span>{" "}
                                                                        {
                                                                            m.fonction
                                                                        }
                                                                    </div>
                                                                )}
                                                                {m.profession && (
                                                                    <div className="text-xs text-gray-600">
                                                                        <span className="font-medium">
                                                                            Profession:
                                                                        </span>{" "}
                                                                        {
                                                                            m.profession
                                                                        }
                                                                    </div>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </div>

                                                    {/* Delete button */}
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            supprimerMembre(idx)
                                                        }
                                                        className={
                                                            STYLES.button.danger
                                                        }
                                                    >
                                                        <Trash2 className="w-4 h-4" />
                                                        Supprimer
                                                    </button>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </div>
                    );
                }

                // Si l'utilisateur a choisi de ne pas ajouter de membres, retourner null
                // (l'étape sera sautée dans la navigation)
                return null;

            case 4: {
                const villeSelected = villesDatabase.find(
                    (v) => v.id == famille.ville,
                );
                const classeSelected = classesDatabase.find(
                    (c) => c.id == famille.classe_id,
                );
                return (
                    <div className="space-y-6 animate-fadeIn">
                        <h3 className="text-xl font-bold text-gray-800 text-center mb-4">
                            Vérification finale
                        </h3>
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div className="p-4 bg-blue-50 rounded-lg border border-blue-100">
                                <h4 className="font-semibold text-blue-800 mb-2">
                                    Famille
                                </h4>
                                <ul className="text-sm space-y-1 text-gray-700">
                                    <li>
                                        <strong>Nom:</strong> {famille.nom}
                                    </li>
                                    <li>
                                        <strong>Ville:</strong>{" "}
                                        {villeSelected
                                            ? villeSelected.nom
                                            : famille.ville}
                                    </li>
                                    <li>
                                        <strong>Quartier:</strong>{" "}
                                        {famille.quartier}
                                    </li>
                                    <li>
                                        <strong>Adresse:</strong>{" "}
                                        {famille.adresse}
                                    </li>
                                    <li>
                                        <strong>Tel:</strong>{" "}
                                        {famille.telephone}
                                    </li>
                                    <li>
                                        <strong>Classe:</strong>{" "}
                                        {classeSelected
                                            ? classeSelected.nom
                                            : "Non sélectionnée"}
                                    </li>
                                </ul>
                            </div>
                            <div className="p-4 bg-green-50 rounded-lg border border-green-100">
                                <h4 className="font-semibold text-green-800 mb-2">
                                    Responsable
                                </h4>
                                <ul className="text-sm space-y-1 text-gray-700">
                                    <li>
                                        <strong>Nom:</strong>{" "}
                                        {responsable.prenom} {responsable.nom}
                                    </li>
                                    <li>
                                        <strong>Email:</strong>{" "}
                                        {responsable.email}
                                    </li>
                                    <li>
                                        <strong>Tel:</strong> {responsable.tel}
                                    </li>
                                    <li>
                                        <strong>Profession:</strong>{" "}
                                        {responsable.profession}
                                    </li>
                                </ul>
                            </div>
                        </div>
                        <div className="p-4 bg-yellow-50 rounded-lg border border-yellow-100">
                            <h4 className="font-semibold text-yellow-800 mb-2 flex items-center gap-2">
                                <Users className="w-4 h-4" /> Membres de la
                                famille ({membres.length})
                            </h4>
                            {membres.length === 0 ? (
                                <p className="text-gray-500">
                                    Aucun membre ajouté
                                </p>
                            ) : (
                                <ul className="space-y-2">
                                    {membres.map((m, idx) => (
                                        <li
                                            key={idx}
                                            className="flex items-center gap-3"
                                        >
                                            <div className="w-8 h-8 rounded-full bg-gray-200 flex items-center justify-center overflow-hidden">
                                                {m.photoPreview ? (
                                                    <img
                                                        src={m.photoPreview}
                                                        alt="photo"
                                                        className="w-full h-full object-cover"
                                                    />
                                                ) : (
                                                    <span className="text-xs font-bold">
                                                        {m.prenom?.[0]}
                                                        {m.nom?.[0]}
                                                    </span>
                                                )}
                                            </div>
                                            <span className="font-medium">
                                                {m.prenom} {m.nom}
                                            </span>
                                            <span className="text-xs text-gray-500">
                                                {m.relation}
                                            </span>
                                            <span className="text-xs text-gray-500">
                                                {m.genre === "M"
                                                    ? "Masculin"
                                                    : m.genre === "F"
                                                      ? "Féminin"
                                                      : ""}
                                            </span>
                                            <span className="text-xs text-gray-500">
                                                {m.dateNaissance}
                                            </span>
                                            {m.baptise && (
                                                <span className="text-xs text-blue-600">
                                                    Baptisé
                                                </span>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                        <div className="border-t pt-4">
                            <label className="flex items-start gap-3 cursor-pointer">
                                <input
                                    ref={consentementRef}
                                    type="checkbox"
                                    checked={consentement}
                                    onChange={(e) =>
                                        setConsentement(e.target.checked)
                                    }
                                    className="mt-1 w-5 h-5 text-blue-600 rounded focus:ring-blue-500"
                                />
                                <span className="text-sm text-gray-600">
                                    J'atteste l'exactitude de ces informations
                                    et accepte la politique de confidentialité
                                    de l'église.
                                </span>
                            </label>
                        </div>
                    </div>
                );
            }
            default:
                return null;
        }
    };

    return (
        <>
            <ToastContainer toasts={toasts} removeToast={removeToast} />
            <div
                className="min-h-screen py-10 px-4"
                style={{
                    background:
                        "linear-gradient(135deg, #6B46C1 0%, #1E40AF 50%, #B6C01A 100%)",
                }}
            >
                {/* Header avec lien retour */}
                <div className="max-w-4xl mx-auto mb-6 flex justify-between items-center">
                    <Link
                        href={withBasePath(
                            "",
                            "/admin/inscriptions/type-selection",
                        )}
                        className="inline-flex items-center gap-2 px-4 py-2 bg-white/15 hover:bg-white/25 rounded-lg transition-all duration-300 text-white font-medium shadow-lg hover:shadow-xl transform hover:scale-105 active:scale-95"
                    >
                        <ArrowLeft size={20} className="flex-shrink-0" />
                        <span>Retour à l'accueil</span>
                    </Link>
                    <button
                        type="button"
                        onClick={() => {
                            if (
                                window.confirm(
                                    "Êtes-vous sûr de vouloir effacer toutes les données du formulaire ?",
                                )
                            ) {
                                // Reset all state
                                setStep(1);
                                setErrors({});
                                setFamille({
                                    nom: "",
                                    adresse: "",
                                    quartier: "",
                                    ville: "",
                                    telephone: "",
                                    telephone2: "",
                                    classe_id: null,
                                });
                                setResponsable({
                                    nom: "",
                                    prenom: "",
                                    email: "",
                                    tel: "",
                                    telephone2: "",
                                    dateNaissance: "",
                                    genre: "",
                                    lienParente: "",
                                    profession: "",
                                    fonction: "",
                                    statutMarital: "",
                                    dateMariage: "",
                                    lieuMariage: "",
                                    dateDivorce: "",
                                    lieuDivorce: "",
                                    dateDeces: "",
                                    lieuDeces: "",
                                    baptise: false,
                                    dateBapteme: "",
                                    lieuBapteme: "",
                                    premiereCommunion: false,
                                    datePremiereCommunion: "",
                                    lieuPremiereCommunion: "",
                                    marieReligieusement: false,
                                    dateMariageReligieux: "",
                                    lieuMariageReligieux: "",
                                    photo: null,
                                    photoPreview: null,
                                });
                                setMembres([]);
                                setMembreTemp({
                                    nom: "",
                                    prenom: "",
                                    email: "",
                                    telephone: "",
                                    relation: "",
                                    genre: "",
                                    dateNaissance: "",
                                    statutMarital: "",
                                    dateMariage: "",
                                    lieuMariage: "",
                                    dateDivorce: "",
                                    lieuDivorce: "",
                                    dateDeces: "",
                                    lieuDeces: "",
                                    dote: "",
                                    lieuDote: "",
                                    lienParente: "",
                                    baptise: false,
                                    dateBapteme: "",
                                    lieuBapteme: "",
                                    premiereCommunion: false,
                                    datePremiereCommunion: "",
                                    lieuPremiereCommunion: "",
                                    marieReligieusement: false,
                                    dateMariageReligieux: "",
                                    lieuMariageReligieux: "",
                                    fonction: "",
                                    profession: "",
                                    photo: null,
                                    photoPreview: null,
                                });
                                setConsentement(false);
                                _setSelectedCity(null);
                                setClassesSearchTerm("");
                                setVillesSearchTerm("");
                                setAdresseInputValue("");
                                setSelectedRolesResponsable([]);
                                setSelectedMembresRoles(new Set());
                                _setHasMembersToAdd(null);

                                // Clear persistent data
                                clearFormPersistedData("registerPasteur_");
                            }
                        }}
                        className="px-4 py-2 bg-red-500 text-white rounded-lg hover:bg-red-600 transition-colors text-sm font-medium"
                    >
                        Effacer le formulaire
                    </button>
                </div>

                <div className="max-w-4xl mx-auto">
                    <div className="text-center mb-8">
                        <h1 className="text-3xl font-bold text-white">
                            Inscription Famille Pasteur
                        </h1>
                        <p className="text-yellow-100">
                            Suivez les étapes pour enregistrer votre famille
                        </p>
                    </div>

                    <div className="bg-white shadow-xl rounded-2xl overflow-hidden">
                        <FormStepper
                            currentStep={step}
                            totalSteps={totalSteps}
                            labels={labels}
                            onStepClick={setStep}
                        />

                        <div className="p-6 md:p-10">
                            {renderStepForm()}

                            <div
                                className={`flex mt-8 gap-4 ${step === 1 ? "justify-end" : "justify-between"}`}
                            >
                                {step > 1 && (
                                    <button
                                        type="button"
                                        onClick={goToPrevStep}
                                        className={`${STYLES.button.secondary} flex items-center gap-2`}
                                    >
                                        <ArrowLeft className="w-4 h-4" />
                                        <span>Retour</span>
                                    </button>
                                )}

                                {/* Step 3: logique conditionnelle */}
                                {step === 3 ? (
                                    <>
                                        <button
                                            type="button"
                                            onClick={() => setStep(4)}
                                            disabled={
                                                hasMembersToAdd === null ||
                                                (hasMembersToAdd === true &&
                                                    membres.length === 0)
                                            }
                                            className={
                                                hasMembersToAdd === null ||
                                                (hasMembersToAdd === true &&
                                                    membres.length === 0)
                                                    ? `${STYLES.button.primary} ml-auto flex items-center gap-2 opacity-40 cursor-not-allowed`
                                                    : `${STYLES.button.primary} ml-auto flex items-center gap-2 shadow-lg scale-105 transition-transform`
                                            }
                                        >
                                            <span>Continuer</span>
                                            <ArrowRight className="w-4 h-4" />
                                        </button>
                                    </>
                                ) : step < totalSteps ? (
                                    // Boutons standard pour les autres steps
                                    <button
                                        type="button"
                                        onClick={goToNextStep}
                                        className={`${STYLES.button.primary} ml-auto flex items-center gap-2`}
                                    >
                                        <span>Continuer</span>
                                        <ArrowRight className="w-4 h-4" />
                                    </button>
                                ) : null}

                                {/* Bouton Soumettre au step 4 */}
                                {step === 4 && (
                                    <button
                                        type="button"
                                        onClick={handleSubmit}
                                        disabled={loading || !consentement}
                                        className={`${STYLES.button.primary} ml-auto disabled:opacity-60 disabled:cursor-not-allowed disabled:transform disabled:hover:scale-100`}
                                    >
                                        {loading ? (
                                            "Envoi..."
                                        ) : (
                                            <>
                                                <Send className="w-4 h-4" />{" "}
                                                Soumettre
                                            </>
                                        )}
                                    </button>
                                )}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}
