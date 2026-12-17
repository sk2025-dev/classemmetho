<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ActeLiturgiquePieceJointe extends Model
{
    use HasFactory;

    protected $table = 'actes_liturgiques_pieces_jointes';

    // Le chemin de stockage disque ne doit jamais être sérialisé vers le
    // frontend : le téléchargement/aperçu passe obligatoirement par la route
    // protégée sacrements.piece (contrôle d'accès SacrementAccess::reads).
    protected $hidden = ['path'];

    protected $fillable = [
        'acte_id',
        'path',
        'original_name',
        'mime_type',
        'size',
        'uploaded_by',
    ];

    public function acte()
    {
        return $this->belongsTo(ActeLiturgique::class, 'acte_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
