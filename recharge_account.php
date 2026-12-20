<?php
    session_start();

    require_once('lib/redirect.php');
    require_once('lib/connect.php');
    require_once('lib/find_user.php');
    require_once('lib/request_token.php');

    auth_level(1);

    $mysqli = connectToDatabase();
    $usernames = $mysqli->query('SELECT DISTINCT TRIM(username) FROM users ORDER BY 1')->fetch_all();
    $mysqli->close();

    // Shown again after each recharge: sending this form twice only adds the money once
    $token = newRequestToken();

    // For the message: the values come from the URL, they are only text
    $username = $_GET['username'] ?? '';
    $details = '';
    if(isset($_GET['amount'], $_GET['credit']) && is_numeric($_GET['amount']) && is_numeric($_GET['credit'])) {
        $details = ' (' . ($_GET['amount'] > 0 ? '+' : '') . formatEuros($_GET['amount']) . ', nouveau solde : ' . formatEuros($_GET['credit']) . ')';
    }
?>

<!DOCTYPE html>
<html>
<head>
    <?php include 'templates/head.php'; ?>

    <title>Kfet - Recharger un compte</title>
</head>
<body>

    <?php include 'templates/nav.php'; ?>

    <div class="margin-top">

        <form method="post" autocomplete="off" action="lib/recharge_account.php" class="standard-form"
              onsubmit="let button = this.querySelector('[type=submit]'); if(button.disabled) return false; button.disabled = true; button.value = 'Envoi…';">
            <h1>Recharger un compte</h1>

            <input type="hidden" name="request_token" value="<?php echo $token; ?>">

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

            <div class="form-group">
                <label for="amount">Montant en euros (centimes acceptés)</label>
                <input type="text" inputmode="decimal" name="amount" id="amount" class="form-control" required
                       placeholder="5 ou 2,50" pattern="\s*-?\d{1,3}([.,]\d{1,2})?\s*€?\s*"
                       title="Un montant en euros, avec au plus 2 chiffres après la virgule : 5, 2,50 ou 0.30">
                <small class="form-text text-muted">Un montant négatif corrige une erreur, sans pouvoir rendre le solde négatif.</small>
            </div>

           <div class="text-center">
                <input type="submit" value="Ajouter" id="btn-validate-lg">
            </div>
        </form>
    </div>

    <script src="<?php echo asset('js/status_message.js'); ?>"></script>
    <script type="text/javascript">
        // Back to this page after a failed sending: the button works again, and the same token avoids a double recharge
        window.addEventListener('pageshow', () => {
            let button = document.querySelector('form [type=submit]')
            button.disabled = false
            button.value = 'Ajouter'
        })

        // Text only: a name must never be read as HTML
        const recharged = $('<div>').text(<?php echo json_encode($username . $details); ?>).html()

        addStatusMessage('update_amount', {
            'success' : 'Les crédits ont bien été mis à jour pour ' + recharged,
            'already_done' : 'Cette recharge avait déjà été enregistrée pour ' + recharged + ' : l\'argent n\'a été ajouté qu\'une seule fois.',
            'invalid_amount' : 'Le montant est invalide : entre 0,01 et 500 €, avec au plus 2 chiffres après la virgule.',
            'no_user' : 'Aucun compte ne correspond à ce nom ou à ce numéro.',
            'ambiguous' : 'Plusieurs personnes ont ce nom : utilise le numéro d\'étudiant.e.',
            'negative_credit' : 'Le solde de ' + recharged + ' ne peut pas devenir négatif.',
            'error' : 'Il y a eu un problème lors de l\'ajout ... Rien n\'a été ajouté.'
        })
    </script>
</body>
</html>
