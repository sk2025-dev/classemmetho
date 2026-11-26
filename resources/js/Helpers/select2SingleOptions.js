export const GENDER_OPTIONS = [
    { value: "M", label: "Masculin" },
    { value: "F", label: "Feminin" },
];

export const EMPLOYMENT_STATUS_OPTIONS = [
    { value: "TRAVAILLEUR", label: "Travailleur(euse)" },
    { value: "RETRAITE", label: "Retraite(e)" },
    { value: "ETUDIANT", label: "Etudiant(e)" },
    { value: "SANS_EMPLOI", label: "Sans emploi" },
];

export const MARITAL_STATUS_OPTIONS = [
    { value: "celibataire", label: "Celibataire" },
    { value: "marie", label: "Marie(e)" },
    { value: "divorce", label: "Divorce(e)" },
    { value: "veuf", label: "Veuf(ve)" },
    { value: "dot", label: "Dot" },
];

export const MEMBER_MARITAL_STATUS_OPTIONS = [
    { value: "Célibataire", label: "Célibataire" },
    { value: "Marié(e)", label: "Marié(e)" },
    { value: "Divorcé(e)", label: "Divorcé(e)" },
    { value: "Veuf(ve)", label: "Veuf(ve)" },
    { value: "Dote", label: "Doté(e)" },
];

export const RESPONSABLE_MARITAL_STATUS_OPTIONS = MARITAL_STATUS_OPTIONS.filter(
    (option) => option.value !== "dot",
);

export const RELATION_OPTIONS = [
    { value: "Père", label: "Père", gender: "M" },
    { value: "Mère", label: "Mère", gender: "F" },
    { value: "Grand-père", label: "Grand-père", gender: "M" },
    { value: "Grand-mère", label: "Grand-mère", gender: "F" },
    { value: "Fils", label: "Fils", gender: "M" },
    { value: "Fille", label: "Fille", gender: "F" },
    { value: "Frère", label: "Frère", gender: "M" },
    { value: "Sœur", label: "Sœur", gender: "F" },
    { value: "Oncle", label: "Oncle", gender: "M" },
    { value: "Tante", label: "Tante", gender: "F" },
    { value: "Cousin", label: "Cousin", gender: "M" },
    { value: "Cousine", label: "Cousine", gender: "F" },
    { value: "Époux", label: "Époux", gender: "M" },
    { value: "Épouse", label: "Épouse", gender: "F" },
    { value: "Beau-père", label: "Beau-père", gender: "M" },
    { value: "Belle-mère", label: "Belle-mère", gender: "F" },
    { value: "Beau-fils", label: "Beau-fils", gender: "M" },
    { value: "Belle-fille", label: "Belle-fille", gender: "F" },
    { value: "Tuteur", label: "Tuteur", gender: "M" },
    { value: "Tutrice", label: "Tutrice", gender: "F" },
    { value: "Ami de la famille", label: "Ami de la famille", gender: null },
    { value: "Neveu", label: "Neveu", gender: "M" },
    { value: "Nièce", label: "Nièce", gender: "F" },
    { value: "Demi-frère", label: "Demi-frère", gender: "M" },
    { value: "Demi-sœur", label: "Demi-sœur", gender: "F" },
    { value: "Petit-fils", label: "Petit-fils", gender: "M" },
    { value: "Petite-fille", label: "Petite-fille", gender: "F" },
    { value: "Arrière-grand-père", label: "Arrière-grand-père", gender: "M" },
    { value: "Arrière-grand-mère", label: "Arrière-grand-mère", gender: "F" },
    { value: "Beau-frère", label: "Beau-frère", gender: "M" },
    { value: "Belle-sœur", label: "Belle-sœur", gender: "F" },
    { value: "Gendre", label: "Gendre", gender: "M" },
    { value: "Conjoint(e)", label: "Conjoint(e)", gender: null },
    { value: "Parrain", label: "Parrain", gender: "M" },
    { value: "Marraine", label: "Marraine", gender: "F" },
    { value: "Responsable", label: "Responsable", gender: null },
    { value: "Chef de famille", label: "Chef de famille", gender: null },
    { value: "Autre", label: "Autre", gender: null },
];

/**
 * Filtrer les relations selon le genre
 * @param {string|null} gender - 'M', 'F' ou null
 * @returns {Array} Relations filtrées
 */
export const getRelationsByGender = (gender) => {
    if (!gender) return [];
    return RELATION_OPTIONS.filter(r => r.gender === null || r.gender === gender);
};

/**
 * Vérifier si une relation est compatible avec un genre
 * @param {string} relation - Valeur de la relation
 * @param {string} gender - 'M' ou 'F'
 * @returns {boolean}
 */
export const isRelationCompatibleWithGender = (relation, gender) => {
    if (!gender || !relation) return true;
    const rel = RELATION_OPTIONS.find(r => r.value === relation);
    return rel ? (rel.gender === null || rel.gender === gender) : true;
};

/** Libellé affiché pour une valeur de relation (slug ancien ou libellé propre). */
export const relationLabelFromValue = (value) => {
    if (!value) return "";
    const raw = String(value).trim();
    const normalized = raw.toLowerCase();
    // Correspondance exacte ou normalisée
    const match = RELATION_OPTIONS.find(
        (option) =>
            option.value === raw ||
            option.value.toLowerCase() === normalized ||
            option.label.toLowerCase() === normalized,
    );
    if (match) return match.label;
    // Fallback : anciens slugs sans accents (ex: "pere" → "Père")
    const SLUG_MAP = {
        "pere":"Père","mere":"Mère","grandpere":"Grand-père","grandmere":"Grand-mère",
        "fils":"Fils","fille":"Fille","frere":"Frère","soeur":"Sœur",
        "oncle":"Oncle","tante":"Tante","cousin":"Cousin","cousine":"Cousine",
        "epoux":"Époux","epouse":"Épouse","beaupere":"Beau-père","bellemere":"Belle-mère",
        "beaufils":"Beau-fils","beaufille":"Belle-fille","tuteur":"Tuteur","tutrice":"Tutrice",
        "ami":"Ami de la famille","neveu":"Neveu","niece":"Nièce",
        "demi_frere":"Demi-frère","demi_soeur":"Demi-sœur",
        "petit_fils":"Petit-fils","petite_fille":"Petite-fille",
        "arriere_grandpere":"Arrière-grand-père","arriere_grandmere":"Arrière-grand-mère",
        "beau_frere":"Beau-frère","belle_soeur":"Belle-sœur",
        "gendre":"Gendre","conjoint":"Conjoint(e)",
        "parrain":"Parrain","marraine":"Marraine",
        "responsable":"Responsable","chef_famille":"Chef de famille","autre":"Autre",
    };
    return SLUG_MAP[normalized] ?? raw;
};

export const buildClasseOptions = (classes = []) =>
    classes.map((option) => ({
        value: option.id,
        label: option.nom,
    }));

export const buildVilleOptions = (villes = []) =>
    villes.map((option) => ({
        value: option.id,
        label: option.nom,
    }));
