<?php
    session_start();

    require_once('lib/redirect.php');
    auth_level(2);

    require_once('lib/backup.php');
    require_once('lib/schema.php');
    $backups = listBackups();
    $mailSettings = getMailSettings();
    $mailState = readBackupMailState();
    $schemaState = readSchemaState();

    function formatDate($timestamp) {
        return $timestamp ? date('d/m/Y H:i', $timestamp) . ' UTC' : 'jamais';
    }
?>
<!DOCTYPE html>
<html>
<head>
    <?php include('templates/head.php') ?>

    <title>Sauvegardes</title>

    <link rel="stylesheet" type="text/css" href="<?php echo asset('css/administrate.css'); ?>"/>
</head>
<body>

    <?php include('templates/nav.php') ?>

    <main>
        <h1 class="text-center">Sauvegardes de la base de données</h1>

        <hr>

        <div class="container bg-light p-5">
            <p>
                Une sauvegarde est créée chaque semaine, lorsque quelqu'un ouvre la page d'accueil, puis envoyée par mail.
                Les <?php echo BACKUP_KEPT; ?> dernières sont conservées.
            </p>
            <p class="text-danger">
                Ces fichiers contiennent des données personnelles : ne les partage pas et ne les mets pas sur GitHub.
            </p>

<?php if(isBackupDue()) { ?>
            <p class="alert alert-warning">
                Aucune sauvegarde récente. Ouvre la page d'accueil puis reviens ici.
                Si rien n'apparaît, vérifie que le site peut écrire dans le dossier backups.
            </p>
<?php } ?>

            <h4>Envoi par mail</h4>
<?php if(!$mailSettings || !$mailSettings['to']) { ?>
            <p class="alert alert-warning">
                L'envoi par mail n'est pas configuré : ajoute les secrets SMTP_USER, SMTP_PASS et MAIL_TO
                sur GitHub (voir le README), puis redéploie.
            </p>
<?php } else { ?>
            <p>
                Destinataires : <?php echo htmlspecialchars(implode(', ', $mailSettings['to'])); ?><br>
                Dernier envoi réussi : <?php echo formatDate($mailState['sent_at'] ?? 0); ?>
            </p>
<?php if(!empty($mailState['error'])) { ?>
            <p class="alert alert-danger">
                Échec du dernier envoi (<?php echo formatDate($mailState['tried'] ?? 0); ?>) :
                <?php echo htmlspecialchars($mailState['error']); ?>.
                Nouvel essai automatique dans l'heure qui suit une visite.
            </p>
<?php } ?>
            <form method="post" action="lib/admin/backup_mail.php" class="mb-4">
                <button type="submit" class="btn btn-outline-primary" onclick="this.disabled = true; this.form.submit();">
                    Envoyer la dernière sauvegarde maintenant
                </button>
            </form>
<?php } ?>

            <h4>Sauvegardes</h4>
            <table class="table table-hover table-sm table-striped bg-light">
                <thead class="thead-dark">
                    <tr>
                        <th scope="col">Date (UTC)</th>
                        <th scope="col">Taille</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
<?php foreach($backups as $filename => $timestamp) { ?>
                    <tr>
                        <td><?php echo date('d/m/Y H:i', $timestamp); ?></td>
                        <td><?php echo ceil(filesize(BACKUP_PATH . $filename) / 1024); ?> Ko</td>
                        <td><a href="lib/admin/backup_download.php?file=<?php echo urlencode($filename); ?>">Télécharger</a></td>
                    </tr>
<?php } ?>
                </tbody>
            </table>

            <h4 class="mt-4">Structure de la base</h4>
            <p>
                La structure suit automatiquement kfet.sql : les tables, colonnes et index qui manquent sont ajoutés
                après chaque déploiement. Rien n'est jamais supprimé.<br>
                Dernière mise à jour : <?php echo formatDate($schemaState['time'] ?? 0); ?>
            </p>
<?php if(!empty($schemaState['errors'])) { ?>
            <div class="alert alert-danger">
                Certaines modifications ont été refusées (sans doute pour ne pas perdre de données) :
                <ul class="mb-0">
<?php foreach($schemaState['errors'] as $error) { ?>
                    <li><code><?php echo htmlspecialchars($error); ?></code></li>
<?php } ?>
                </ul>
            </div>
<?php } ?>
        </div>
    </main>

    <script src="<?php echo asset('js/status_message.js'); ?>"></script>
    <script>
        addStatusMessage('mail', {
            'success': 'La sauvegarde a été envoyée.',
            'no_backup': 'Il n\'y a encore aucune sauvegarde à envoyer.',
            'not_configured': 'L\'envoi par mail n\'est pas configuré.',
            'error': 'L\'envoi a échoué, le détail est affiché sur la page.'
        })
    </script>
</body>
</html>
