<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

// Charge les fichiers de routes décentralisés
require __DIR__.'/web/auth.php';
require __DIR__.'/web/public.php';
require __DIR__.'/web/admin.php';
require __DIR__.'/web/conducteur.php';
require __DIR__.'/web/responsable_famille.php';
require __DIR__.'/web/pasteur.php';
require __DIR__.'/web/membre_famille.php';
require __DIR__.'/web/president_conducteurs.php';
require __DIR__.'/web/secretariat.php';
require __DIR__.'/web/fimeco.php';
require __DIR__.'/web/consentement.php';
require __DIR__.'/web/sacrements.php';
require __DIR__.'/web/tresorier.php';
require __DIR__.'/web/live_photo.php';
require __DIR__.'/web/inscriptions_disabled.php';