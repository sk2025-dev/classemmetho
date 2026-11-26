/**
 * Règles de validation métier partagées entre frontend et backend
 * Ces règles doivent correspondre exactement à celles du backend (validateBusinessRules)
 */

/**
 * Relations masculines (incompatibles avec genre F)
 */
export const MASCULINE_RELATIONS = [
    'Père', 'Grand-père', 'Fils', 'Frère', 'Oncle', 'Cousin', 'Époux',
    'Beau-père', 'Beau-fils', 'Tuteur', 'Neveu', 'Demi-frère', 'Petit-fils',
    'Arrière-grand-père', 'Beau-frère', 'Gendre', 'Parrain'
];

/**
 * Relations féminines (incompatibles avec genre M)
 */
export const FEMININE_RELATIONS = [
    'Mère', 'Grand-mère', 'Fille', 'Sœur', 'Tante', 'Cousine', 'Épouse',
    'Belle-mère', 'Belle-fille', 'Tutrice', 'Nièce', 'Demi-sœur', 'Petite-fille',
    'Arrière-grand-mère', 'Belle-sœur', 'Marraine'
];

/**
 * Vérifier la cohérence genre ↔ relation
 * @param {string} genre - 'M' ou 'F'
 * @param {string} relation - Valeur de la relation
 * @returns {string|null} Message d'erreur ou null si valide
 */
export function validateGenderRelation(genre, relation) {
    if (!genre || !relation) return null;

    if (genre === 'M' && FEMININE_RELATIONS.includes(relation)) {
        return `La relation « ${relation} » est incompatible avec le genre Masculin.`;
    }
    if (genre === 'F' && MASCULINE_RELATIONS.includes(relation)) {
        return `La relation « ${relation} » est incompatible avec le genre Féminin.`;
    }
    return null;
}

/**
 * Vérifier l'ordre chronologique des sacrements
 * @param {Object} data - Données du formulaire
 * @returns {Object} Erreurs trouvées (champ -> message)
 */
export function validateSacramentsChronology(data) {
    const errors = {};

    const dateBapteme = data.date_bapteme || data.dateBapteme || null;
    const datePremiereCommunion = data.date_premiere_communion || data.datePremiereCommunion || null;
    const dateMariageReligieux = data.date_mariage_religieux || data.dateMariageReligieux || null;
    const dateNaissance = data.date_naissance || data.dateNaissance || null;

    // 1. Baptême ≤ 1ère communion
    if (dateBapteme && datePremiereCommunion && dateBapteme > datePremiereCommunion) {
        errors.date_premiere_communion = 'La date de la première communion doit être postérieure ou égale à la date du baptême.';
    }

    // 2. 1ère communion ≤ Mariage religieux
    if (datePremiereCommunion && dateMariageReligieux && datePremiereCommunion > dateMariageReligieux) {
        errors.date_mariage_religieux = 'La date du mariage religieux doit être postérieure ou égale à la date de la première communion.';
    }

    // 3. Dates sacrements ≥ date de naissance
    if (dateBapteme && dateNaissance && dateBapteme < dateNaissance) {
        errors.date_bapteme = 'La date du baptême ne peut pas être antérieure à la date de naissance.';
    }
    if (datePremiereCommunion && dateNaissance && datePremiereCommunion < dateNaissance) {
        errors.date_premiere_communion = 'La date de la première communion ne peut pas être antérieure à la date de naissance.';
    }
    if (dateMariageReligieux && dateNaissance && dateMariageReligieux < dateNaissance) {
        errors.date_mariage_religieux = 'La date du mariage religieux ne peut pas être antérieure à la date de naissance.';
    }

    return errors;
}

/**
 * Validation métier complète
 * @param {Object} data - Données du formulaire
 * @returns {Object} Erreurs trouvées (champ -> message)
 */
export function validateBusinessRules(data) {
    const errors = {};

    // 1. Cohérence genre ↔ relation
    const genderRelationError = validateGenderRelation(data.genre, data.relation);
    if (genderRelationError) {
        errors.relation = genderRelationError;
    }

    // 2. Ordre chronologique sacrements
    const sacramentsErrors = validateSacramentsChronology(data);
    Object.assign(errors, sacramentsErrors);

    return errors;
}

/**
 * Validation pour une personne (responsable ou membre) avec préfixe
 * @param {Object} data - Données de la personne
 * @param {string} prefix - Préfixe pour les clés d'erreur (ex: 'responsable.', 'membres.0.')
 * @returns {Object} Erreurs avec clés préfixées
 */
export function validatePersonRules(data, prefix = '') {
    const errors = validateBusinessRules(data);
    const prefixedErrors = {};
    for (const [field, message] of Object.entries(errors)) {
        prefixedErrors[`${prefix}${field}`] = message;
    }
    return prefixedErrors;
}

/**
 * Valider un formulaire complet (responsable + membres)
 * @param {Object} formData - Données complètes du formulaire
 * @returns {Object} Toutes les erreurs
 */
export function validateFamilyForm(formData) {
    const allErrors = {};

    // Valider le responsable
    if (formData.responsable) {
        const responsableErrors = validatePersonRules(formData.responsable, 'responsable.');
        Object.assign(allErrors, responsableErrors);
    }

    // Valider chaque membre
    if (formData.membres && Array.isArray(formData.membres)) {
        formData.membres.forEach((membre, index) => {
            const membreErrors = validatePersonRules(membre, `membres.${index}.`);
            Object.assign(allErrors, membreErrors);
        });
    }

    return allErrors;
}