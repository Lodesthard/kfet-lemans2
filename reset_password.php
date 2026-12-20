<?php
    session_start();

    require_once('lib/redirect.php');
    require_once('lib/connect.php');

    // Baristas and admins
    auth_level(1);

    $mysqli = connectToDatabase();
    $usernames = $mysqli->query('SELECT DISTINCT TRIM(username) FROM users ORDER BY 1')->fetch_all();
    $mysqli->close();
?>

<!DOCTYPE html>
<html>
<head>
    <?php include 'templates/head.php'; ?>

    <title>Kfet - Réinitialiser un mot de passe</title>
</head>
<body>

    <?php include 'templates/nav.php'; ?>

    <div class="margin-top">

        <form method="post" autocomplete="off" action="lib/reset_password.php" class="standard-form"
              onsubmit="return confirm('Réinitialiser le mot de passe de ' + this.elements['username-or-student-number'].value + ' ?');">
            <h1>Réinitialiser un mot de passe</h1>

            <p>
                Le mot de passe actuel ne fonctionnera plus. La personne en choisit un nouveau elle-même avec
                <b>« Première connexion ? »</b> sur la page de connexion, avec son numéro d'étudiant.e.
                Son solde et ses commandes sont conservés.
            </p>

            <div class="form-group">
                <label for="username">Nom complet ou numéro d'étudiant.e</label>
                <input type="text" id="username" name="username-or-student-number" list="usernames" class="form-control"
                       placeholder="Tom de Pasquale ou 182355" required>
            </div>

            <datalist id="usernames">
<?php foreach($usernames as $row) { ?>
                <option><?php echo htmlspecialchars($row[0]); ?></option>
<?php } ?>
            </datalist>

            <div class="text-center">
                <input type="submit" value="Réinitialiser" id="btn-validate-lg">
            </div>
        </form>
    </div>

    <script src="<?php echo asset('js/status_message.js'); ?>"></script>
    <script type="text/javascript">
        // Text only: a name must never be read as HTML
        const resetUser = $('<div>').text(<?php echo json_encode($_GET['username'] ?? ''); ?>).html()

        addStatusMessage('reset_password', {
            'success' : 'Le mot de passe de ' + resetUser + ' est réinitialisé. Iel doit maintenant en choisir un nouveau avec « Première connexion ? ».',
            'no_user' : 'Aucun compte ne correspond à ce nom ou à ce numéro.',
            'ambiguous' : 'Plusieurs personnes ont ce nom : utilise le numéro d\'étudiant.e.',
            'forbidden' : 'Seul.e un.e administrateurice peut réinitialiser le mot de passe de ' + resetUser + '.',
            'error' : 'Il y a eu un problème, le mot de passe n\'a pas été modifié.'
        })
    </script>
</body>
</html>
