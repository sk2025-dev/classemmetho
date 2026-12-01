<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
    <div style="background: linear-gradient(135deg, #6B46C1 0%, #1E40AF 100%); padding: 30px; border-radius: 10px 10px 0 0; text-align: center;">
        <h1 style="color: white; margin: 0; font-size: 24px;">Nouvelle responsabilité familiale</h1>
    </div>

    <div style="background: #f9f9f9; padding: 30px; border-radius: 0 0 10px 10px; border: 1px solid #eee;">
        <p style="font-size: 16px;">Bonjour,</p>

        <p style="font-size: 16px;">
            Vous avez été désigné <strong>responsable de la famille « {{ $familyNom }} »</strong> (ID: {{ $familyId }}).
        </p>

        <p style="font-size: 16px;">
            Vos droits d'administration sont maintenant actifs. Vous pouvez :
        </p>

        <ul style="font-size: 16px; padding-left: 20px;">
            <li>Gérer les membres de la famille (ajouter, modifier, supprimer)</li>
            <li>Modifier les informations de la famille</li>
            <li>Accéder à la trésorerie complète (projections, Fimeco, campagnes)</li>
            <li>Gérer les transferts de classe</li>
            <li>Créer et gérer les annonces</li>
        </ul>

        <div style="background: #fff3cd; border: 1px solid #ffeaa7; padding: 15px; border-radius: 5px; margin: 20px 0;">
            <p style="margin: 0; font-size: 14px; color: #856404;">
                <strong>Note :</strong> L'ancien responsable (ID: {{ $oldResponsableId }}) devient membre ordinaire de la famille.
            </p>
        </div>

        <p style="font-size: 16px;">
            Connectez-vous à votre espace <strong>Responsable Famille</strong> pour commencer.
        </p>

        <hr style="border: none; border-top: 1px solid #ddd; margin: 30px 0;">

        <p style="font-size: 12px; color: #888; text-align: center;">
            Ceci est un email automatique, merci de ne pas y répondre.
        </p>
    </div>
</body>
</html>