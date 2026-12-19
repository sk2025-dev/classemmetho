/**
 * Formatage central des dates pour toute l'interface.
 *
 * Règle produit : aucune date brute (ISO/US) ne doit être affichée à
 * l'utilisateur — toujours dd/mm/yyyy, ou dd/mm/yyyy HH:mm dès qu'une
 * heure est présente.
 *
 * Attention : les champs `<input type="date">` exigent le format ISO
 * (AAAA-MM-JJ) dans leur attribut value — ne pas passer ces valeurs par
 * ces helpers.
 */

/**
 * Date seule → dd/mm/yyyy (null si vide/invalide).
 * On lit directement AAAA-MM-JJ pour éviter le décalage d'un jour dû au
 * fuseau horaire (Laravel sérialise une colonne `date` en « 2026-12-20T00:00:00Z »).
 */
export function formatDateFr(value) {
  if (!value) return null;
  const m = String(value).match(/^(\d{4})-(\d{2})-(\d{2})/);
  if (m) return `${m[3]}/${m[2]}/${m[1]}`;
  const d = new Date(String(value).replace(" ", "T"));
  if (Number.isNaN(d.getTime())) return String(value);
  return d.toLocaleDateString("fr-FR", {
    day: "2-digit",
    month: "2-digit",
    year: "numeric",
  });
}

/**
 * Date + heure → dd/mm/yyyy HH:mm (null si vide/invalide).
 * Accepte « 2026-12-19 14:30 » (payload Laravel) comme « 2026-12-19T14:30:00Z » (ISO).
 * Pour les horodatages avec fuseau (ISO Z), la conversion en heure locale
 * navigateur est volontaire : l'heure affichée est celle du poste de l'utilisateur.
 */
export function formatDateTimeFr(value) {
  if (!value) return null;
  const d = new Date(String(value).replace(" ", "T"));
  if (Number.isNaN(d.getTime())) return null;
  return d.toLocaleString("fr-FR", {
    day: "2-digit",
    month: "2-digit",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
}