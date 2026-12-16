/**
 * Sélecteur harmonisé de l'heure du culte (créneaux « 07h30 » / « 09h30 » ou « Autre »).
 *
 * Quand « Autre » est choisi, un champ `<input type="time">` obligatoire est affiché :
 * la valeur saisie (format HH:MM, ex. « 11:30 ») est envoyée dans
 * `details.heure_culte_libre` et validée côté backend. À l'affichage, la valeur est
 * reformattée au style local « 11h30 » (voir heureCulteFinale / heureCulteLabel).
 * Les valeurs legacy (« 7h30 », « 07:30 »…) restent acceptées à l'affichage.
 */

const CRENEAUX = ["07h30", "09h30"];

/**
 * Valeur finale à afficher pour une heure du culte :
 * l'heure libre quand le créneau « Autre » est choisi, sinon le créneau lui-même.
 */
export function heureCulteResolve(value, libreValue) {
    if (!value) return "";
    if (String(value).trim().toLowerCase() === "autre") {
        return String(libreValue ?? "").trim();
    }
    return value;
}

export default function HeureCulteSelector({
    value,
    libreValue,
    onChange,
    onChangeLibre,
    error,
    selectClassName = "",
    inputClassName = "",
}) {
    const estAutre = String(value ?? "").trim().toLowerCase() === "autre";

    return (
        <div className="space-y-2">
            <select
                value={value || ""}
                className={selectClassName}
                onChange={(e) => onChange(e.target.value)}
            >
                <option value="">-- Choisir une heure --</option>
                {CRENEAUX.map((h) => (
                    <option key={h} value={h}>
                        {h}
                    </option>
                ))}
                <option value="Autre">Autre</option>
            </select>
            {estAutre && (
                // Sélecteur d'heure natif : la valeur est toujours au format HH:MM
                <input
                    type="time"
                    value={libreValue || ""}
                    className={inputClassName}
                    onChange={(e) => onChangeLibre(e.target.value)}
                />
            )}
            {error && (
                <p className="text-xs text-red-600 mt-1">{error}</p>
            )}
        </div>
    );
}