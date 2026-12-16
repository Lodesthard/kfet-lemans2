<?php
    session_start();

    require_once('lib/redirect.php');
    auth_level(2);

    require_once('lib/backup.php');
    $backups = listBackups();
?>
<!DOCTYPE html>
<html>
<head>
    <?php include('templates/head.php') ?>

    <title>Sauvegardes</title>

    <link rel="stylesheet" type="text/css" href="css/administrate.css"/>
</head>
<body>

    <?php include('templates/nav.php') ?>

    <main>
        <h1 class="text-center">Sauvegardes de la base de données</h1>

        <hr>

        <div class="container bg-light p-5">
            <p>
                Une sauvegarde est créée toutes les 2 semaines, lorsque quelqu'un ouvre la page d'accueil.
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
        </div>
    </main>
</body>
</html>
