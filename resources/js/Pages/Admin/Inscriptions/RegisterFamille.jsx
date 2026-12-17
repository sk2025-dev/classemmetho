import React, { useState, useEffect, useRef } from "react";
import axios from "axios";
import { Link } from "@inertiajs/react";
import AddressAutocomplete from "../../../Components/AddressAutocomplete";
import Select2Fonction from "../../../Components/Select2Fonction";
import Select2Single from "../../../Components/Select2Single";
import { sanitizeUppercasePrenom } from "../../../Helpers/nameSanitizers";
import {
    GENDER_OPTIONS,
    EMPLOYMENT_STATUS_OPTIONS,
    MARITAL_STATUS_OPTIONS,
    RESPONSABLE_MARITAL_STATUS_OPTIONS,
    RELATION_OPTIONS,
    relationLabelFromValue,
    buildClasseOptions,
    buildVilleOptions,
    getRelationsByGender,
} from "../../../Helpers/select2SingleOptions";
import { useDebounce } from "../../../Hooks/useDebounce";
import { useFormErrors } from "../../../Hooks/useFormErrors";
import {
    usePersistentState,
    clearFormPersistedData,
} from "../../../Hooks/usePersistentState";
import { useToastWithErrorHandling } from "../../../Hooks/useToastWithErrorHandling";
import ToastContainer from "../../../Components/ToastContainer";
import FormField from "@/Components/FormField";
import { withBasePath } from "../../../Utils/urlHelper";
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
    Edit,
    ArrowLeft,
    ArrowRight,
    Send,
    UserPlus,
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

const MEMBRE_TEMP_INITIAL = {
    nom: "", prenom: "", email: "", telephone: "", relation: "",
    genre: "", dateNaissance: "", statutMarital: "",
    dateMariage: "", lieuMariage: "",
    dateDivorce: "", lieuDivorce: "",
    dateDeces: "", lieuDeces: "",
    dote: "", lieuDote: "",
    lienParente: "",
    baptise: false, dateBapteme: "", lieuBapteme: "",
    premiereCommunion: false, datePremiereCommunion: "", lieuPremiereCommunion: "",
    marieReligieusement: false, dateMariageReligieux: "", lieuMariageReligieux: "",
    fonction: "", employment_status: "", profession_detail: "", niveau_etude: "",
    photo: null, photoPreview: null,
};

// --- Main Component ---
export default function RegisterFamille({
    labels = ["Famille", "Responsable", "Membres", "Vérification"],
}) {
    // --- États ---
    const [step, setStep] = usePersistentState("registerFamille_step", 1);
    const {
        errors,
        setErrors,
        getFieldError,
        handleServerErrors,
    } = useFormErrors();
    const {
        toasts,
        removeToast,
        success: showSuccess,
        error: showError,
        warning: showWarning,
    } = useToastWithErrorHandling();
    const [loading, setLoading] = useState(false);
    const [editingMemberIndex, setEditingMemberIndex] = useState(null);

    // Base de données locales
    const [classesDatabase, setClassesDatabase] = useState([]);
    const [villesDatabase, setVillesDatabase] = useState([]);

    // Recherche et Dropdowns
    const [classesSearchTerm, setClassesSearchTerm] = usePersistentState(
        "registerFamille_classesSearchTerm",
        "",
    );
    const [_showClassesDropdown, _setShowClassesDropdown] = useState(false);
    const [villesSearchTerm, setVillesSearchTerm] = usePersistentState(
        "registerFamille_villesSearchTerm",
        "",
    );
    const [_showVillesDropdown, _setShowVillesDropdown] = useState(false);

    // États pour l'adresse autocomplete
    const [adresseInputValue, setAdresseInputValue] = usePersistentState(
        "registerFamille_adresseInputValue",
        "",
    );

    // Debounce pour l'adresse
    const _debouncedAdresseTerm = useDebounce(adresseInputValue, 500);

    // Données du formulaire
    const [famille, setFamille] = usePersistentState(
        "registerFamille_famille",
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
        "registerFamille_responsable",
        {
            nom: "",
            prenom: "",
            email: "",
            tel: "",
            telephone2: "",
            dateNaissance: "",
            genre: "",
            lienParente: "",
            employment_status: "",
            profession_detail: "",
            niveau_etude: "",
            fonction: "",
            statutMarital: "",
            dateMariage: "",
            lieuMariage: "",
            dateDivorce: "",
            lieuDivorce: "",
            dateDeces: "",
            lieuDeces: "",
            dote: "",
            lieuDote: "",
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
        "registerFamille_membres",
        [],
    );
    const [membreTemp, setMembreTemp] = usePersistentState(
        "registerFamille_membreTemp",
        { ...MEMBRE_TEMP_INITIAL,
        },
        { excludeKeys: ["photo", "photoPreview"] },
    );

    const [consentement, setConsentement] = usePersistentState(
        "registerFamille_consentement",
        false,
    );
    const [hasMembersToAdd, _setHasMembersToAdd] = usePersistentState(
        "registerFamille_hasMembersToAdd",
        null,
    );
    const [churchRoles, setChurchRoles] = useState([]);
    const [selectedRolesResponsable, setSelectedRolesResponsable] =
        usePersistentState("registerFamille_selectedRolesResponsable", []);
    const [_selectedMembresRoles, _setSelectedMembresRoles] = usePersistentState(
        "registerFamille_selectedMembresRoles",
        [],
    );
    const [_selectedCity, _setSelectedCity] = usePersistentState(
        "registerFamille_selectedCity",
        null,
    );

    // Relations filtrées selon le genre (responsable + membres)
    const [filteredRelationsResponsable, setFilteredRelationsResponsable] = useState([]);
    const [filteredRelationsMembres, setFilteredRelationsMembres] = useState([]);

    // Refs
    const familyNameRef = useRef(null);
    const respNameRef = useRef(null);
    const respPrenomRef = useRef(null);
    const respEmailRef = useRef(null);
    const classesDropdownRef = useRef(null);
    const villesDropdownRef = useRef(null);

    const totalSteps = labels.length;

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
                    setChurchRoles(
                        rolesData.data && Array.isArray(rolesData.data)
                            ? rolesData.data
                            : Array.isArray(rolesData)
                              ? rolesData
                              : [],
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

    // Purger les IDs de fonctions obsolètes (ex: fonctions combinées supprimées par migration)
    useEffect(() => {
        if (churchRoles.length > 0) {
            const validIds = new Set(churchRoles.map((r) => String(r.id)));
            setSelectedRolesResponsable((prev) =>
                (Array.isArray(prev) ? prev : []).filter((id) =>
                    validIds.has(String(id)),
                ),
            );
            _setSelectedMembresRoles((prev) =>
                (Array.isArray(prev) ? prev : []).filter((id) =>
                    validIds.has(String(id)),
                ),
            );
        }
        // Setters issue de usePersistentState (useState) : références stables.
    }, [churchRoles, setSelectedRolesResponsable, _setSelectedMembresRoles]);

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

        if (!membreTemp.nom) newErrors["membre.nom"] = "Nom requis";
        if (!membreTemp.prenom) newErrors["membre.prenom"] = "Prénom requis";
        if (membreTemp.email && !/^\S+@\S+\.\S+$/.test(membreTemp.email))
            newErrors["membre.email"] = "Adresse email invalide";
        if (!membreTemp.relation)
            newErrors["membre.relation"] = "Relation requise";
        if (!membreTemp.dateNaissance)
            newErrors["membre.dateNaissance"] = "Date de naissance requise";
        else if (new Date(membreTemp.dateNaissance) > new Date())
            newErrors["membre.dateNaissance"] =
                "La date ne doit pas être dans le futur";

        // Si fourni, valider le format téléphone
        if (membreTemp.telephone && !isValidPhoneFormat(membreTemp.telephone)) {
            newErrors["membre.telephone"] =
                "Doit contenir exactement 10 chiffres";
        }

        if (!membreTemp.genre) newErrors["membre.genre"] = "Genre requis";
        if (!membreTemp.statutMarital)
            newErrors["membre.statutMarital"] = "Statut marital requis";
        if (!membreTemp.employment_status)
            newErrors["membre.employment_status"] = "Statut d'emploi requis";
        if (membreTemp.employment_status === "TRAVAILLEUR" && !membreTemp.profession_detail)
            newErrors["membre.profession_detail"] = "Profession requise";
        // niveau_etude optionnel

        // Validation compatibilité genre / lien de parenté (côté client)
        if (membreTemp.genre && membreTemp.relation) {
            const filteredRelations = getRelationsByGender(membreTemp.genre);
            const isCompatible = filteredRelations.some(opt => opt.value === membreTemp.relation);
            if (!isCompatible) {
                newErrors["membre.relation"] = `Le lien de parenté « ${membreTemp.relation} » n'est pas compatible avec le genre ${membreTemp.genre === 'M' ? 'Masculin' : 'Féminin'}.`;
            }
        } else if (!membreTemp.genre && membreTemp.relation) {
            newErrors["membre.relation"] = "Le lien de parenté ne peut pas être défini sans avoir sélectionné un genre.";
        }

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

        if (Object.keys(newErrors).length > 0) {
            setErrors(newErrors);
            return;
        }

        // Vérifier si on édite un membre ou on en ajoute un nouveau
        if (editingMemberIndex !== null) {
            // Mettre à jour le membre existant
            const updatedMembres = [...membres];
            updatedMembres[editingMemberIndex] = { ...membreTemp };
            setMembres(updatedMembres);
            showSuccess("Membre modifié avec succès !");

            // Réinitialiser le mode édition
            setEditingMemberIndex(null);
        } else {
            // Ajouter le nouveau membre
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
        }

        // Reset formulaire
        setTimeout(() => {
            setMembreTemp({ ...MEMBRE_TEMP_INITIAL });
            setErrors({});
        }, 500);
    };

    const editerMembre = (index) => {
        setMembreTemp({ ...MEMBRE_TEMP_INITIAL, ...membres[index] });
        setEditingMemberIndex(index);
        document
            .querySelector("[data-member-form]")
            ?.scrollIntoView({ behavior: "smooth" });
    };

    const annulerEdition = () => {
        setEditingMemberIndex(null);
        setMembreTemp({ ...MEMBRE_TEMP_INITIAL });
        setErrors({});
    };

    const supprimerMembre = (index) => {
        const membreName = `${membres[index].prenom} ${membres[index].nom}`;
        if (
            window.confirm(`Êtes-vous sûr de vouloir supprimer ${membreName} ?`)
        ) {
            const updatedMembres = membres.filter((_, i) => i !== index);
            setMembres(updatedMembres);
            showSuccess(`${membreName} a été supprimé(e).`);
        }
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
            else if (new Date(responsable.dateNaissance) > new Date())
                newErrors["responsable.dateNaissance"] =
                    "La date ne doit pas être dans le futur";
            if (!responsable.genre) newErrors["responsable.genre"] = "Requis";
            if (!responsable.employment_status)
                newErrors["responsable.employment_status"] =
                    "Statut d'emploi requis";
            if (responsable.employment_status === "TRAVAILLEUR" && !responsable.profession_detail)
                newErrors["responsable.profession_detail"] = "Requis";
            // niveau_etude optionnel
            if (!responsable.statutMarital)
                newErrors["responsable.statutMarital"] = "Requis";
            if (!responsable.lienParente)
                newErrors["responsable.lienParente"] = "Requis";

            // Validation compatibilité genre / lien de parenté (côté client)
            if (responsable.genre && responsable.lienParente) {
                const filteredRelations = getRelationsByGender(responsable.genre);
                const isCompatible = filteredRelations.some(opt => opt.value === responsable.lienParente);
                if (!isCompatible) {
                    newErrors["responsable.lienParente"] = `Le lien de parenté « ${responsable.lienParente} » n'est pas compatible avec le genre ${responsable.genre === 'M' ? 'Masculin' : 'Féminin'}.`;
                }
            } else if (!responsable.genre && responsable.lienParente) {
                newErrors["responsable.lienParente"] = "Le lien de parenté ne peut pas être défini sans avoir sélectionné un genre.";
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
            if (getFieldError("famille.nom") && familyNameRef.current)
                familyNameRef.current.focus();
            else if (getFieldError("responsable.nom") && respNameRef.current)
                respNameRef.current.focus();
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

        // Valider le statut marital du responsable
        if (responsable.statutMarital === "marie") {
            if (!responsable.dateMariage)
                validationErrors["responsable.dateMariage"] =
                    "Date du mariage requise";
            if (!responsable.lieuMariage)
                validationErrors["responsable.lieuMariage"] =
                    "Lieu du mariage requis";
        }
        if (responsable.statutMarital === "divorce") {
            if (!responsable.dateDivorce)
                validationErrors["responsable.dateDivorce"] =
                    "Date du divorce requise";
            if (!responsable.lieuDivorce)
                validationErrors["responsable.lieuDivorce"] =
                    "Lieu du divorce requis";
        }
        if (responsable.statutMarital === "veuf") {
            if (!responsable.dateDeces)
                validationErrors["responsable.dateDeces"] =
                    "Date du décès requise";
            if (!responsable.lieuDeces)
                validationErrors["responsable.lieuDeces"] =
                    "Lieu du décès requis";
        }
        if (responsable.statutMarital === "dot") {
            if (!responsable.dote)
                validationErrors["responsable.dote"] =
                    "Date de la dote requise";
            if (!responsable.lieuDote)
                validationErrors["responsable.lieuDote"] =
                    "Lieu de la dote requis";
        }

        // Validation compatibilité genre / lien de parenté (côté client)
        if (responsable.genre && responsable.lienParente) {
            const filteredRelations = getRelationsByGender(responsable.genre);
            const isCompatible = filteredRelations.some(opt => opt.value === responsable.lienParente);
            if (!isCompatible) {
                validationErrors["responsable.lienParente"] = `Le lien de parenté « ${responsable.lienParente} » n'est pas compatible avec le genre ${responsable.genre === 'M' ? 'Masculin' : 'Féminin'}.`;
            }
        } else if (!responsable.genre && responsable.lienParente) {
            validationErrors["responsable.lienParente"] = "Le lien de parenté ne peut pas être défini sans avoir sélectionné un genre.";
        }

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
                    // Validation compatibilité genre / lien de parenté pour les membres
                    if (m.genre && m.relation) {
                        const filteredRelations = getRelationsByGender(m.genre);
                        const isCompatible = filteredRelations.some(opt => opt.value === m.relation);
                        if (!isCompatible) {
                            memberErrors.push(
                                `Membre ${idx + 1}: Le lien de parenté « ${m.relation} » n'est pas compatible avec le genre ${m.genre === 'M' ? 'Masculin' : 'Féminin'}.`
                            );
                        }
                    } else if (!m.genre && m.relation) {
                        memberErrors.push(
                            `Membre ${idx + 1}: Le lien de parenté ne peut pas être défini sans genre.`
                        );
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
                    if (
                        m.employment_status === "TRAVAILLEUR" &&
                        !m.profession_detail
                    ) {
                        memberErrors.push(
                            `Membre ${idx + 1}: Profession requise`,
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
            const lines = [];
            Object.values(validationErrors).forEach((err) => {
                if (typeof err === "string" && err.includes("\n")) {
                    err.split("\n").filter(Boolean).forEach((e) => lines.push(e));
                } else if (err) {
                    lines.push(err);
                }
            });
            showError(
                <div>
                    <div className="font-semibold mb-1">Veuillez corriger les erreurs suivantes :</div>
                    <ul className="list-disc list-inside space-y-0.5 text-sm">
                        {lines.map((l, i) => <li key={i}>{l}</li>)}
                    </ul>
                </div>
            );
            setErrors(validationErrors);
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
            showWarning("Veuillez accepter le consentement.");
            return;
        }

        setLoading(true);

        const formData = new FormData();

        // === 1. FAMILLE ===
        const familleFields = [
            "nom",
            "adresse",
            "quartier",
            "ville",
            "telephone",
            "telephone2",
            "classe_id",
        ];
        familleFields.forEach((k) => {
            const v = famille[k];
            if (v !== null && v !== undefined && v !== "") {
                let valueToSend = v;
                if ((k === "telephone" || k === "telephone2") && valueToSend) {
                    valueToSend = valueToSend.toString().replace(/^225/, "");
                }
                formData.append(`famille[${k}]`, valueToSend);
            }
        });

        // === 2. RESPONSABLE ===
        const responsableFields = [
            "nom",
            "prenom",
            "email",
            "tel",
            "telephone2",
            "dateNaissance",
            "genre",
            "employment_status",
            "profession_detail",
            "niveau_etude",
            "statutMarital",
            "lienParente",
            "photo",
            "baptise",
            "dateBapteme",
            "lieuBapteme",
            "premiereCommunion",
            "datePremiereCommunion",
            "lieuPremiereCommunion",
            "marieReligieusement",
            "dateMariageReligieux",
            "lieuMariageReligieux",
            "dateMariage",
            "lieuMariage",
            "dateDivorce",
            "lieuDivorce",
            "dateDeces",
            "lieuDeces",
            "dote",
            "lieuDote",
        ];
        responsableFields.forEach((k) => {
            const v = responsable[k];
            if (k === "photo") {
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
            } else if (v !== null && v !== undefined && v !== "") {
                let valueToSend = v;
                // Convertir les booléens en "1"/"0"
                if (typeof v === "boolean") {
                    valueToSend = v ? "1" : "0";
                }
                // Nettoyer les téléphones
                if (
                    k === "tel" &&
                    valueToSend &&
                    typeof valueToSend === "string"
                ) {
                    valueToSend = valueToSend.toString().replace(/^225/, "");
                }
                formData.append(`responsable[${k}]`, valueToSend);
            }
        });

        if (responsable.lienParente) {
            formData.append("responsable[relation]", responsable.lienParente);
        }

        // Fonctions du responsable (uniquement IDs valides)
        const validFonctionIds = new Set(churchRoles.map((r) => String(r.id)));
        (Array.isArray(selectedRolesResponsable) ? selectedRolesResponsable : [])
            .filter((id) => validFonctionIds.has(String(id)))
            .forEach((id) => {
                formData.append("responsable[fonction_ids][]", id);
            });

        // === 3. MEMBRES ===
        if (membres.length > 0) {
            
            const membreFields = [
                "nom",
                "prenom",
                "email",
                "telephone",
                "relation",
                "genre",
                "dateNaissance",
                "statutMarital",
                "employment_status",
                "profession_detail",
                "niveau_etude",
                "lienParente",
                "photo",
                "dateMariage",
                "lieuMariage",
                "dateDivorce",
                "lieuDivorce",
                "dateDeces",
                "lieuDeces",
                "dote",
                "lieuDote",
                "baptise",
                "dateBapteme",
                "lieuBapteme",
                "premiereCommunion",
                "datePremiereCommunion",
                "lieuPremiereCommunion",
                "marieReligieusement",
                "dateMariageReligieux",
                "lieuMariageReligieux",
            ];

            membres.forEach((m, i) => {
                // Envoyer fonction_ids comme tableau (uniquement IDs valides)
                if (Array.isArray(m.fonction_ids) && m.fonction_ids.length > 0) {
                    m.fonction_ids
                        .filter((id) => validFonctionIds.has(String(id)))
                        .forEach((id) => {
                            formData.append(`membres[${i}][fonction_ids][]`, id);
                        });
                }

                membreFields.forEach((k) => {
                    const v = m[k];

                    // Les champs requis doivent TOUJOURS être envoyés au backend
                    const requiredFields = [
                        "email",
                        "nom",
                        "prenom",
                        "genre",
                        "dateNaissance",
                        "relation",
                        "employment_status",
                        "profession_detail",
                        "statutMarital",
                    ];
                    const shouldSendEmpty = requiredFields.includes(k);

                    if (k === "photo") {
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
                    } else if (
                        shouldSendEmpty ||
                        (v !== null && v !== undefined && v !== "")
                    ) {
                        let valueToSend = v || "";
                        // Convertir les booléens en "1"/"0"
                        if (typeof v === "boolean") {
                            valueToSend = v ? "1" : "0";
                        }
                        // Nettoyer les téléphones
                        if (
                            k === "telephone" &&
                            valueToSend &&
                            typeof valueToSend === "string"
                        ) {
                            valueToSend = valueToSend
                                .toString()
                                .replace(/^225/, "");
                        }
                        formData.append(`membres[${i}][${k}]`, valueToSend);
                    }
                });
            });
        }

        formData.append("type", "famille");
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

            const res = await axios.post(
                withBasePath("", "/admin/inscriptions/famille"),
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
                profession_detail: "",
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
                employment_status: "",
                profession_detail: "",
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
            _setSelectedMembresRoles(new Set());

            // Effacer les données sauvegardées après soumission réussie
            clearFormPersistedData("registerFamille_");
            localStorage.removeItem("registerWelcomeState");
        } catch (err) {
            const apiErrors = err?.response?.data?.errors || {};
            const apiMessage = err?.response?.data?.message;

            // LOG: Afficher les erreurs exactes du serveur COMPLÈTEMENT
            console.error(
                "ERREURS DE VALIDATION DU SERVEUR - Status:",
                err?.response?.status,
            );
            console.error("Message:", apiMessage);
            

            if (Object.keys(apiErrors).length > 0) {
                // Construire un message d'erreur clair et lisible pour le toast
                const errorList = Object.entries(apiErrors).flatMap(
                    ([field, messages]) => {
                        if (Array.isArray(messages)) {
                            return messages.map((msg) => `${field}: ${msg}`);
                        }
                        return [`${field}: ${messages}`];
                    },
                );

                const errorTitle = "ERREURS DE VALIDATION";
                const errorBody = errorList.join("\n");
                const fullErrorMessage = `${errorTitle}\n\n${errorBody}`;

                showError(fullErrorMessage);
                handleServerErrors(
                    apiErrors,
                    "Veuillez corriger les erreurs ci-dessus.",
                );
                setStep(1);
            } else if (apiMessage) {
                showError(`${apiMessage}`);
            } else {
                showError(
                    "Une erreur est survenue lors de la soumission. Veuillez réessayer.",
                );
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
                            {getFieldError("famille.nom") && (
                                <p className="text-red-500 text-xs mt-1">
                                    {getFieldError("famille.nom")}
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
                                    hasError={Boolean(
                                        getFieldError("famille.ville"),
                                    )}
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
                                {getFieldError("famille.telephone") && (
                                    <p className="text-red-500 text-xs mt-1">
                                        {getFieldError("famille.telephone")}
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
                                hasError={Boolean(
                                    getFieldError("famille.classe_id"),
                                )}
                            />
                            {getFieldError("famille.classe_id") && (
                                <p className="text-red-500 text-xs mt-1">
                                    {getFieldError("famille.classe_id")}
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
                                {getFieldError("responsable.nom") && (
                                    <p className="text-red-500 text-xs mt-1">
                                        {getFieldError("responsable.nom")}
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
                                {getFieldError("responsable.prenom") && (
                                    <p className="text-red-500 text-xs mt-1">
                                        {getFieldError("responsable.prenom")}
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
                                {getFieldError("responsable.tel") && (
                                    <p className="text-red-500 text-xs mt-1">
                                        {getFieldError("responsable.tel")}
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
                                        const currentRelation = responsable.lienParente;
                                        const isCompatible = filtered.some(opt => opt.value === currentRelation);
                                        setResponsable({
                                            ...responsable,
                                            genre: newGenre,
                                            lienParente: isCompatible ? currentRelation : "",
                                        });
                                    }}
                                    placeholder="Sélectionner..."
                                    hasError={Boolean(
                                        getFieldError("responsable.genre"),
                                    )}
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
                                    value={responsable.lienParente}
                                    onChange={(e) =>
                                        setResponsable({
                                            ...responsable,
                                            lienParente: e.target.value,
                                        })
                                    }
                                    placeholder={responsable.genre ? "Sélectionner un lien de parenté" : "Sélectionnez d'abord le genre"}
                                    hasError={Boolean(
                                        getFieldError(
                                            "responsable.lienParente",
                                        ),
                                    )}
                                    disabled={!responsable.genre}
                                />
                                {!responsable.genre && (
                                    <p className="text-amber-600 text-xs mt-1">
                                        Veuillez d'abord sélectionner le genre pour activer ce champ.
                                    </p>
                                )}
                                {getFieldError("responsable.lienParente") && (
                                    <p className="text-red-500 text-xs mt-1">
                                        {getFieldError("responsable.lienParente")}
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
                                            profession_detail: "",
                                            niveau_etude: "",
                                        })
                                    }
                                    placeholder="Sélectionner un statut"
                                    hasError={Boolean(
                                        getFieldError(
                                            "responsable.employment_status",
                                        ),
                                    )}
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

                        {responsable.employment_status === "TRAVAILLEUR" && (
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <FormField
                                    label="Profession / Activité"
                                    icon={Briefcase}
                                    required
                                    hint="ex: Infirmier, Comptable"
                                >
                                    <input
                                        className="w-full h-12 border border-gray-300 rounded-lg px-4 outline-none"
                                        value={responsable.profession_detail || ""}
                                        onChange={(e) =>
                                            setResponsable({
                                                ...responsable,
                                                profession_detail: e.target.value,
                                            })
                                        }
                                        placeholder="ex: Enseignant, Commerçant"
                                    />
                                    {getFieldError("responsable.profession_detail") && (
                                        <p className="text-red-500 text-xs mt-1">
                                            {getFieldError("responsable.profession_detail")}
                                        </p>
                                    )}
                                </FormField>
                            </div>
                        )}
                        {responsable.employment_status === "ETUDIANT" && (
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <FormField label="Niveau d'étude" icon={Briefcase} required>
                                    <input
                                        className="w-full h-12 border border-gray-300 rounded-lg px-4 outline-none"
                                        value={responsable.niveau_etude || ""}
                                        onChange={(e) => setResponsable({ ...responsable, niveau_etude: e.target.value })}
                                        placeholder="ex: Licence, Master, BTS..."
                                    />
                                    {getFieldError("responsable.niveau_etude") && (
                                        <p className="text-red-500 text-xs mt-1">{getFieldError("responsable.niveau_etude")}</p>
                                    )}
                                </FormField>
                            </div>
                        )}

                        <div className="grid grid-cols-1 md:grid-cols-1 gap-4">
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
                                    hasError={Boolean(
                                        getFieldError(
                                            "responsable.statutMarital",
                                        ),
                                    )}
                                />
                                {getFieldError("responsable.statutMarital") && (
                                    <p className="text-red-500 text-xs mt-1">
                                        {getFieldError(
                                            "responsable.statutMarital",
                                        )}
                                    </p>
                                )}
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
                        {responsable.statutMarital === "dot" && (
                            <div className="space-y-4">
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <FormField
                                        label="Date de la dote"
                                        icon={Calendar}
                                        required
                                    >
                                        <input
                                            type="date"
                                            max={new Date().toISOString().split('T')[0]}
                                            className="w-full h-10 border border-gray-300 rounded-lg px-3 outline-none"
                                            value={responsable.dote}
                                            onChange={(e) =>
                                                setResponsable({
                                                    ...responsable,
                                                    dote: e.target.value,
                                                })
                                            }
                                        />
                                    </FormField>
                                    <FormField
                                        label="Lieu de la dote"
                                        icon={Building}
                                    >
                                        <input
                                            className="w-full h-10 border border-gray-300 rounded-lg px-3 outline-none"
                                            value={responsable.lieuDote}
                                            onChange={(e) =>
                                                setResponsable({
                                                    ...responsable,
                                                    lieuDote: e.target.value,
                                                })
                                            }
                                            placeholder="ex: Maison familiale"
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
                // TOUJOURS afficher la question + le formulaire si "Oui"
                return (
                    <div className="space-y-6 animate-fadeIn">
                        {/* SECTION 1: Question Oui/Non - TOUJOURS VISIBLE */}
                        <div className="text-center space-y-4 p-6 bg-blue-50 rounded-xl border-2 border-blue-200">
                            <div className="inline-flex items-center justify-center w-16 h-16 bg-blue-100 rounded-full">
                                <Users className="w-8 h-8 text-blue-600" />
                            </div>
                            <h3 className="text-xl font-bold text-gray-800">
                                Voulez-vous ajouter des membres à la famille?
                            </h3>
                            <p className="text-sm text-gray-600">
                                Vous pouvez ajouter des enfants, conjoints,
                                parents ou autres membres.
                            </p>

                            <div className="flex gap-4 justify-center pt-2">
                                <button
                                    type="button"
                                    onClick={() => _setHasMembersToAdd(false)}
                                    className={
                                        hasMembersToAdd === false
                                            ? "px-8 py-3 rounded-lg bg-red-500 text-white font-semibold shadow-lg ring-2 ring-red-300 transition-all transform scale-105"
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
                                            ? `${STYLES.button.primary} shadow-lg ring-2 ring-blue-300 transform scale-105`
                                            : STYLES.button.primary
                                    }
                                >
                                    Oui, ajouter des membres
                                </button>
                            </div>
                        </div>

                        {/* SECTION 2: Formulaire si "Oui" est sélectionné */}
                        {hasMembersToAdd === true && (
                            <div className="space-y-6 p-6 bg-white rounded-xl border border-gray-300 shadow-md">
                                <h4 className="text-lg font-semibold text-gray-800 mb-4">
                                    Ajouter les membres de la famille
                                </h4>

                                {getFieldError("membres") && (
                                    <div className="p-4 bg-red-50 border border-red-200 rounded-lg text-red-700 text-sm">
                                        {getFieldError("membres")}
                                    </div>
                                )}

                                {/* Photo Upload */}
                                <div className="w-full p-6 bg-gradient-to-br from-blue-50 to-indigo-50 rounded-xl border-2 border-blue-200 shadow-md">
                                    <div className="flex flex-col items-center gap-3">
                                        <h5 className="text-sm font-bold text-gray-800">
                                            Photo du membre
                                        </h5>
                                        <div className="relative">
                                            <div className="w-20 h-20 rounded-full bg-white overflow-hidden border-3 border-blue-400 shadow-lg ring-3 ring-blue-100">
                                                {membreTemp.photoPreview ? (
                                                    <img
                                                        src={membreTemp.photoPreview}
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
                                            onChange={(e) => handlePhotoChange(e, "membre")}
                                            className="file:py-1 file:px-3 file:rounded file:bg-blue-600 file:text-white file:cursor-pointer file:font-semibold file:border-0 file:hover:bg-blue-700 file:transition-colors file:text-xs"
                                        />
                                        <p className="text-xs text-gray-600 text-center">
                                            JPEG, PNG, JPG (max 5MB)
                                        </p>
                                    </div>
                                </div>

                                {/* Champs du membre */}
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <FormField label="Nom" icon={User} required>
                                        <input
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
                                        {getFieldError("membre.nom") && (
                                            <p className="text-red-500 text-xs mt-1">
                                                {getFieldError("membre.nom")}
                                            </p>
                                        )}
                                    </FormField>
                                    <FormField
                                        label="Prénom"
                                        icon={User}
                                        required
                                    >
                                        <input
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
                                        {getFieldError("membre.prenom") && (
                                            <p className="text-red-500 text-xs mt-1">
                                                {getFieldError("membre.prenom")}
                                            </p>
                                        )}
                                    </FormField>
                                </div>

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
                                            hasError={Boolean(
                                                getFieldError("membre.genre"),
                                            )}
                                        />
                                        {getFieldError("membre.genre") && (
                                            <p className="text-red-500 text-xs mt-1">
                                                {getFieldError("membre.genre")}
                                            </p>
                                        )}
                                    </FormField>
                                    <FormField
                                        label="Date de naissance"
                                        icon={Calendar}
                                        required
                                    >
                                        <input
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
                                        {getFieldError(
                                            "membre.dateNaissance",
                                        ) && (
                                            <p className="text-red-500 text-xs mt-1">
                                                {getFieldError(
                                                    "membre.dateNaissance",
                                                )}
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
                                                    profession_detail: "",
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
                                    <FormField
                                        label="Fonction dans l'église"
                                        icon={Users}
                                    >
                                        <Select2Fonction
                                            value={Array.isArray(membreTemp.fonction_ids) ? membreTemp.fonction_ids : []}
                                            onChange={(e) => {
                                                if (!e.target.value) return;
                                                setMembreTemp({
                                                    ...membreTemp,
                                                    fonction_ids: e.target.value,
                                                });
                                            }}
                                            options={churchRoles}
                                            placeholder="Sélectionner une fonction..."
                                            excludedFunctions={[
                                                "Marqueur de présence",
                                                "Bureau des conducteurs",
                                            ]}
                                        />
                                    </FormField>
                                </div>

                                {membreTemp.employment_status === "TRAVAILLEUR" && (
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <FormField label="Profession / Activité" icon={Briefcase} required>
                                            <input
                                                className={STYLES.input}
                                                value={membreTemp.profession_detail || ""}
                                                onChange={(e) =>
                                                    setMembreTemp({
                                                        ...membreTemp,
                                                        profession_detail: e.target.value,
                                                    })
                                                }
                                                placeholder="Ex: Enseignant..."
                                            />
                                            {getFieldError("membre.profession_detail") && (
                                                <p className="text-red-500 text-xs mt-1">
                                                    {getFieldError("membre.profession_detail")}
                                                </p>
                                            )}
                                        </FormField>
                                    </div>
                                )}
                                {membreTemp.employment_status === "ETUDIANT" && (
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <FormField label="Niveau d'étude" icon={Briefcase} required>
                                            <input className={STYLES.input} value={membreTemp.niveau_etude || ""}
                                                onChange={(e) => setMembreTemp({ ...membreTemp, niveau_etude: e.target.value })}
                                                placeholder="ex: Licence, Master, BTS..." />
                                            {getFieldError("membre.niveau_etude") && (
                                                <p className="text-red-500 text-xs mt-1">{getFieldError("membre.niveau_etude")}</p>
                                            )}
                                        </FormField>
                                    </div>
                                )}

                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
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
                                            hasError={Boolean(
                                                getFieldError(
                                                    "membre.relation",
                                                ),
                                            )}
                                            disabled={!membreTemp.genre}
                                        />
                                        {!membreTemp.genre && (
                                            <p className="text-amber-600 text-xs mt-1">
                                                Veuillez d'abord sélectionner le genre pour activer ce champ.
                                            </p>
                                        )}
                                        {getFieldError("membre.relation") && (
                                            <p className="text-red-500 text-xs mt-1">
                                                {getFieldError(
                                                    "membre.relation",
                                                )}
                                            </p>
                                        )}
                                    </FormField>
                                </div>

                                {/* Statut Marital */}
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <FormField
                                        label="Statut Marital"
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
                                            hasError={Boolean(
                                                getFieldError(
                                                    "membre.statutMarital",
                                                ),
                                            )}
                                        />
                                    </FormField>
                                    <FormField
                                        label="Téléphone (optionnel)"
                                        icon={Phone}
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
                                                value={membreTemp.telephone}
                                                onChange={(e) =>
                                                    setMembreTemp({
                                                        ...membreTemp,
                                                        telephone:
                                                            formatPhoneNumber(
                                                                e.target.value,
                                                            ),
                                                    })
                                                }
                                            />
                                        </div>
                                    </FormField>
                                </div>

                                {/* Champs conditionnels pour mariage/divorce/veuvage */}
                                {membreTemp.statutMarital === "marie" && (
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 p-4 bg-gray-50 rounded-lg">
                                        <FormField
                                            label="Date du mariage"
                                            icon={Calendar}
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
                                        </FormField>
                                        <FormField
                                            label="Lieu du mariage"
                                            icon={Building}
                                        >
                                            <input
                                                className={STYLES.input}
                                                placeholder="ex: Mairie d'Abidjan"
                                                value={membreTemp.lieuMariage}
                                                onChange={(e) =>
                                                    setMembreTemp({
                                                        ...membreTemp,
                                                        lieuMariage:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </FormField>
                                    </div>
                                )}

                                {membreTemp.statutMarital === "divorce" && (
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 p-4 bg-gray-50 rounded-lg">
                                        <FormField
                                            label="Date du divorce"
                                            icon={Calendar}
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
                                        </FormField>
                                        <FormField
                                            label="Lieu du divorce"
                                            icon={Building}
                                        >
                                            <input
                                                className={STYLES.input}
                                                placeholder="ex: Tribunal"
                                                value={membreTemp.lieuDivorce}
                                                onChange={(e) =>
                                                    setMembreTemp({
                                                        ...membreTemp,
                                                        lieuDivorce:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </FormField>
                                    </div>
                                )}

                                {membreTemp.statutMarital === "veuf" && (
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 p-4 bg-gray-50 rounded-lg">
                                        <FormField
                                            label="Date du décès du conjoint"
                                            icon={Calendar}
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
                                        </FormField>
                                        <FormField
                                            label="Lieu du décès"
                                            icon={Building}
                                        >
                                            <input
                                                className={STYLES.input}
                                                placeholder="ex: Hôpital"
                                                value={membreTemp.lieuDeces}
                                                onChange={(e) =>
                                                    setMembreTemp({
                                                        ...membreTemp,
                                                        lieuDeces:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </FormField>
                                    </div>
                                )}

                                {membreTemp.statutMarital === "dot" && (
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 p-4 bg-gray-50 rounded-lg">
                                        <FormField
                                            label="Date de la dot"
                                            icon={Calendar}
                                        >
                                            <input
                                                type="date"
                                                max={new Date().toISOString().split('T')[0]}
                                                className={STYLES.input}
                                                value={membreTemp.dote}
                                                onChange={(e) =>
                                                    setMembreTemp({
                                                        ...membreTemp,
                                                        dote: e.target.value,
                                                    })
                                                }
                                            />
                                        </FormField>
                                        <FormField
                                            label="Lieu de la dot"
                                            icon={Building}
                                        >
                                            <input
                                                className={STYLES.input}
                                                placeholder="ex: Village"
                                                value={membreTemp.lieuDote}
                                                onChange={(e) =>
                                                    setMembreTemp({
                                                        ...membreTemp,
                                                        lieuDote:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </FormField>
                                    </div>
                                )}

                                {/* Informations religieuses */}
                                <div className="p-4 bg-blue-50 rounded-lg border border-blue-200">
                                    <h5 className="font-semibold text-blue-800 mb-4">
                                        Informations religieuses
                                    </h5>

                                    {/* Baptême */}
                                    <div className="mb-4">
                                        <label className="flex items-center gap-2 cursor-pointer">
                                            <input
                                                type="checkbox"
                                                checked={membreTemp.baptise}
                                                onChange={(e) =>
                                                    setMembreTemp({
                                                        ...membreTemp,
                                                        baptise:
                                                            e.target.checked,
                                                    })
                                                }
                                                className="w-4 h-4 text-blue-600 rounded"
                                            />
                                            <span className="text-sm font-medium text-gray-800">
                                                Baptisé(e)
                                            </span>
                                        </label>
                                        {membreTemp.baptise && (
                                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mt-3 ml-6">
                                                <FormField
                                                    label="Date du baptême"
                                                    icon={Calendar}
                                                >
                                                    <input
                                                        type="date"
                                                        max={new Date().toISOString().split('T')[0]}
                                                        className="w-full h-10 border border-gray-300 rounded-lg px-3 outline-none"
                                                        value={
                                                            membreTemp.dateBapteme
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
                                                <FormField
                                                    label="Lieu du baptême"
                                                    icon={Building}
                                                >
                                                    <input
                                                        className="w-full h-10 border border-gray-300 rounded-lg px-3 outline-none"
                                                        placeholder="ex: Église"
                                                        value={
                                                            membreTemp.lieuBapteme
                                                        }
                                                        onChange={(e) =>
                                                            setMembreTemp({
                                                                ...membreTemp,
                                                                lieuBapteme:
                                                                    e.target
                                                                        .value,
                                                            })
                                                        }
                                                    />
                                                </FormField>
                                            </div>
                                        )}
                                    </div>

                                    {/* Première communion */}
                                    <div className="mb-4">
                                        <label className="flex items-center gap-2 cursor-pointer">
                                            <input
                                                type="checkbox"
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
                                                className="w-4 h-4 text-blue-600 rounded"
                                            />
                                            <span className="text-sm font-medium text-gray-800">
                                                Première communion
                                            </span>
                                        </label>
                                        {membreTemp.premiereCommunion && (
                                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mt-3 ml-6">
                                                <FormField
                                                    label="Date de la première communion"
                                                    icon={Calendar}
                                                >
                                                    <input
                                                        type="date"
                                                        max={new Date().toISOString().split('T')[0]}
                                                        className="w-full h-10 border border-gray-300 rounded-lg px-3 outline-none"
                                                        value={
                                                            membreTemp.datePremiereCommunion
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
                                                <FormField
                                                    label="Lieu de la première communion"
                                                    icon={Building}
                                                >
                                                    <input
                                                        className="w-full h-10 border border-gray-300 rounded-lg px-3 outline-none"
                                                        placeholder="ex: Église"
                                                        value={
                                                            membreTemp.lieuPremiereCommunion
                                                        }
                                                        onChange={(e) =>
                                                            setMembreTemp({
                                                                ...membreTemp,
                                                                lieuPremiereCommunion:
                                                                    e.target
                                                                        .value,
                                                            })
                                                        }
                                                    />
                                                </FormField>
                                            </div>
                                        )}
                                    </div>

                                    {/* Mariage religieux */}
                                    <div>
                                        <label className="flex items-center gap-2 cursor-pointer">
                                            <input
                                                type="checkbox"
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
                                                className="w-4 h-4 text-blue-600 rounded"
                                            />
                                            <span className="text-sm font-medium text-gray-800">
                                                Mariage religieux
                                            </span>
                                        </label>
                                        {membreTemp.marieReligieusement && (
                                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mt-3 ml-6">
                                                <FormField
                                                    label="Date du mariage religieux"
                                                    icon={Calendar}
                                                >
                                                    <input
                                                        type="date"
                                                        max={new Date().toISOString().split('T')[0]}
                                                        className="w-full h-10 border border-gray-300 rounded-lg px-3 outline-none"
                                                        value={
                                                            membreTemp.dateMariageReligieux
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
                                                <FormField
                                                    label="Lieu du mariage religieux"
                                                    icon={Building}
                                                >
                                                    <input
                                                        className="w-full h-10 border border-gray-300 rounded-lg px-3 outline-none"
                                                        placeholder="ex: Église"
                                                        value={
                                                            membreTemp.lieuMariageReligieux
                                                        }
                                                        onChange={(e) =>
                                                            setMembreTemp({
                                                                ...membreTemp,
                                                                lieuMariageReligieux:
                                                                    e.target
                                                                        .value,
                                                            })
                                                        }
                                                    />
                                                </FormField>
                                            </div>
                                        )}
                                    </div>
                                </div>
                                <div className="flex justify-end gap-3 pt-4 border-t">
                                    {editingMemberIndex !== null && (
                                        <button
                                            type="button"
                                            onClick={annulerEdition}
                                            className={STYLES.button.secondary}
                                        >
                                            Annuler
                                        </button>
                                    )}
                                    <button
                                        type="button"
                                        onClick={ajouterMembre}
                                        className={`${STYLES.button.primary} flex items-center gap-2`}
                                    >
                                        <UserPlus className="w-4 h-4" />
                                        <span>
                                            {editingMemberIndex !== null
                                                ? "Enregistrer les modifications"
                                                : "Ajouter ce membre"}
                                        </span>
                                    </button>
                                </div>
                            </div>
                        )}

                        {/* SECTION 3: Liste des membres ajoutés */}
                        {membres.length > 0 && (
                            <div className="space-y-3">
                                <h4 className="font-semibold text-green-800 mb-3">
                                    Membres ajoutés ({membres.length})
                                </h4>
                                {membres.map((m, idx) => (
                                    <div
                                        key={idx}
                                        className="p-4 bg-gradient-to-r from-white to-green-50 border border-green-200 rounded-xl shadow-sm hover:shadow-lg transition-all duration-300"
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
                                                            src={m.photoPreview}
                                                            alt="photo"
                                                            className="w-full h-full object-cover"
                                                        />
                                                    ) : (
                                                        <Users className="w-6 h-6 text-gray-400" />
                                                    )}
                                                </div>
                                                <div className="flex-1">
                                                    <div className="font-bold text-gray-800">
                                                        {m.prenom} {m.nom}
                                                    </div>
                                                    <div className="text-sm text-gray-600 space-y-1 mt-2">
                                                        <div>
                                                            <span className="font-medium">
                                                                Relation:
                                                            </span>{" "}
                                                            {relationLabelFromValue(m.relation)} •{" "}
                                                            {m.genre === "M"
                                                                ? "Masculin"
                                                                : "Féminin"}
                                                        </div>
                                                        {m.email && (
                                                            <div>
                                                                <span className="font-medium">
                                                                    Email:
                                                                </span>{" "}
                                                                {m.email}
                                                            </div>
                                                        )}
                                                        {m.telephone && (
                                                            <div>
                                                                <span className="font-medium">
                                                                    Téléphone:
                                                                </span>{" "}
                                                                {m.telephone}
                                                            </div>
                                                        )}
                                                        <div>
                                                            <span className="font-medium">
                                                                Né le:
                                                            </span>{" "}
                                                            {m.dateNaissance}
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
                                                                    : m.statutMarital ===
                                                                        "veuf"
                                                                      ? "Veuf(ve)"
                                                                      : "Doté(e)"}
                                                        </div>
                                                        {m.statutMarital ===
                                                            "marie" && (
                                                            <div className="text-xs text-blue-600">
                                                                Marié le{" "}
                                                                {m.dateMariage}{" "}
                                                                à{" "}
                                                                {m.lieuMariage}
                                                            </div>
                                                        )}
                                                        {m.statutMarital ===
                                                            "divorce" && (
                                                            <div className="text-xs text-orange-600">
                                                                Divorcé le{" "}
                                                                {m.dateDivorce}{" "}
                                                                à{" "}
                                                                {m.lieuDivorce}
                                                            </div>
                                                        )}
                                                        {m.statutMarital ===
                                                            "veuf" && (
                                                            <div className="text-xs text-gray-600">
                                                                Décédé le{" "}
                                                                {m.dateDeces} à{" "}
                                                                {m.lieuDeces}
                                                            </div>
                                                        )}
                                                        {m.statutMarital ===
                                                            "dot" && (
                                                            <div className="text-xs text-purple-600">
                                                                Doté le {m.dote}{" "}
                                                                à {m.lieuDote}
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
                                                        {m.premiereCommunion && (
                                                            <div className="text-xs text-blue-600">
                                                                Première
                                                                communion
                                                                {m.datePremiereCommunion &&
                                                                    ` le ${m.datePremiereCommunion}`}
                                                                {m.lieuPremiereCommunion &&
                                                                    ` à ${m.lieuPremiereCommunion}`}
                                                            </div>
                                                        )}
                                                        {m.marieReligieusement && (
                                                            <div className="text-xs text-red-600">
                                                                Marié
                                                                religieusement
                                                                {m.dateMariageReligieux &&
                                                                    ` le ${m.dateMariageReligieux}`}
                                                                {m.lieuMariageReligieux &&
                                                                    ` à ${m.lieuMariageReligieux}`}
                                                            </div>
                                                        )}
                                                        {m.profession_detail && (
                                                            <div className="text-xs text-gray-600">
                                                                <span className="font-medium">
                                                                    Profession:
                                                                </span>{" "}
                                                                {m.profession_detail}
                                                            </div>
                                                        )}
                                                        {m.fonction && (
                                                            <div className="text-xs text-blue-600">
                                                                <span className="font-medium">
                                                                    Fonction:
                                                                </span>{" "}
                                                                {m.fonction}
                                                            </div>
                                                        )}
                                                    </div>
                                                </div>
                                            </div>

                                            {/* Edit and Delete buttons */}
                                            <div className="flex gap-2">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        editerMembre(idx)
                                                    }
                                                    className="px-3 py-2 bg-blue-500 text-white rounded-lg hover:bg-blue-600 transition-colors text-sm font-medium flex items-center gap-2"
                                                >
                                                    <Edit className="w-4 h-4" />
                                                    Modifier
                                                </button>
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
                                    </div>
                                ))}
                            </div>
                        )}

                        {/* SECTION 4: Message d'erreur si "Oui" mais pas de membres */}
                        {hasMembersToAdd === true && membres.length === 0 && (
                            <div className="p-4 bg-yellow-50 border-l-4 border-yellow-400 rounded">
                                <p className="text-yellow-800 font-medium">
                                    Veuillez ajouter au moins un membre avant
                                    de continuer
                                </p>
                            </div>
                        )}
                    </div>
                );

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
                                        {responsable.profession_detail ||
                                            responsable.niveau_etude ||
                                            "—"}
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
                                                {relationLabelFromValue(m.relation)}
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
                        className="inline-flex items-center gap-2 text-white hover:text-yellow-300 font-semibold transition-colors"
                    >
                        <ArrowLeft size={20} />
                        Retour à l'accueil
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
                                    employment_status: "",
                                    profession_detail: "",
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
                                    employment_status: "",
                                    profession_detail: "",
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
                                _setSelectedMembresRoles(new Set());
                                _setHasMembersToAdd(null);

                                // Clear persistent data
                                clearFormPersistedData("registerFamille_");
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
                            Inscription Famille
                        </h1>
                        <p className="text-yellow-100">
                            Suivez les étapes pour enregistrer votre famille
                        </p>
                    </div>

                    <div className="bg-gradient-to-br from-blue-50 to-white shadow-xl rounded-2xl overflow-hidden">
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
                                        className={STYLES.button.secondary}
                                    >
                                        <ArrowLeft className="w-4 h-4" /> Retour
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
                                        className={`${STYLES.button.primary} ml-auto`}
                                    >
                                        Continuer{" "}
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
