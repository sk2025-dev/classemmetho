<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Traits\TrackModifications;

class Classe extends Model
{
    use HasFactory, TrackModifications;

    protected $table = 'classes';

    protected $fillable = [
        'nom',
        'description',
        'conducteur',
        'logo_path',
        'cachet_path',
        'theme_texte',
        'has_tribus',
        'carte_virtuelle_active',
        'nombre_membres',
        'status',
    ];

    protected $casts = [
        'has_tribus' => 'boolean',
        'carte_virtuelle_active' => 'boolean',
    ];

    public function users()
    {
        return $this->hasMany(User::class, 'classe_id');
    }

    public function families()
    {
        return $this->hasMany(Family::class, 'classe_id');
    }

    public function inscriptions()
    {
        return $this->hasMany(Inscription::class, 'classe_id');
    }

    /**
     * Actes liturgiques liés à cette classe.
     */
    public function actesLiturgiques()
    {
        return $this->hasMany(ActeLiturgique::class, 'classe_id');
    }

    /**
     * Le conducteur responsable de cette classe.
     */
    public function conducteur()
    {
        return $this->belongsTo(User::class, 'conducteur');
    }

    /**
     * Comptes utilisateurs rôle conducteur rattachés à cette classe (classe_id).
     */
    public function conducteurs()
    {
        return $this->hasMany(User::class, 'classe_id')->where('role', 'conducteur');
    }

    /**
     * Comptes utilisateurs rôle responsable_famille rattachés à cette classe (classe_id).
     */
    public function responsables()
    {
        return $this->hasMany(User::class, 'classe_id')->where('role', 'responsable_famille');
    }

    /**
     * Membres de la classe (rôle membre_famille).
     */
    public function membres()
    {
        return $this->hasMany(User::class, 'classe_id')->where('role', 'membre_famille');
    }

    /**
     * Programmes d'activités (événements) de la classe.
     */
    public function programmes()
    {
        return $this->hasMany(SpecialEvent::class, 'class_id');
    }

    /**
     * Tribus de la classe (uniquement pertinent si has_tribus est actif).
     */
    public function tribus()
    {
        return $this->hasMany(Tribu::class, 'classe_id');
    }

    /**
     * Relations pour l'audit
     */
    public function deletedBy()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function updatedByUser()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
