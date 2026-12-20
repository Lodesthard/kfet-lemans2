<?php
	session_start();

	require_once('lib/redirect.php');
	auth_level(0);

	// Include the database connect file
	require_once('lib/connect.php');
	require_once('lib/asset.php');
	require_once('lib/favorites.php');
	$mysqli = connectToDatabase();

	// Update the session variables
	$req = 'SELECT bdlc_member, credit FROM users WHERE id = ?';
	if($stmt = $mysqli->prepare($req)) {
		$stmt->bind_param('i', $_SESSION['id']);
		$stmt->execute();

		$stmt->bind_result($bdlc_member, $credit);
		while($stmt->fetch()) {
			$_SESSION['bdlc_member'] = $bdlc_member;
			$_SESSION['credit'] = $credit;
		}
		$stmt->close();
	}

	// Everything the page shows, in 3 queries: every query is a round trip to the database server
	$productsByCategory = [];
	foreach($mysqli->query('SELECT id, name, price, bdlc_price, category, image FROM products ORDER BY id')->fetch_all(MYSQLI_ASSOC) as $product) {
		$productsByCategory[$product['category']][] = $product;
	}
	$events = $mysqli->query('SELECT name, image FROM events')->fetch_all(MYSQLI_ASSOC);
	$favorites = getFavorites($mysqli, $_SESSION['id'], 4);
	$mysqli->close();

	function actualPrice($product) {
		return (isset($_SESSION['bdlc_member']) && $_SESSION['bdlc_member']) ? $product['bdlc_price'] : $product['price'];
	}

	/**
	 * onclick of a product: json_encode keeps the quotes of a name from breaking the JavaScript
	 */
	function showDetailsAction($product, $imageUrl) {
		return htmlspecialchars('showItemDetails(' . (int) $product['id'] . ', ' . json_encode($product['name']) . ', '
			. (float) actualPrice($product) . ', ' . json_encode(htmlspecialchars_decode($imageUrl)) . ')');
	}

	function displayCategory($category) {
		global $productsByCategory;

		foreach($productsByCategory[$category] ?? [] as $row) {
			$image = asset('res/images/products/' . $row['image']);
?>
<div class="presentation-card" id="<?php echo htmlspecialchars($row['id']); ?>" onclick="<?php echo showDetailsAction($row, $image); ?>">
  <img class="card-picture" src="<?php echo $image; ?>" loading="lazy" decoding="async" alt="">
  <div class="content">
      <h4 class="card-name"><?php echo htmlspecialchars($row['name']); ?></h4>
      <h4 class="card-subtitles">Prix unitaire: <?php echo htmlspecialchars(actualPrice($row)); ?> €</h4>
  </div>
</div>
<?php
		}
	}
?>

<!DOCTYPE html>
<html>
	<head>
		<title>Kfet - Accueil</title>

		<?php include "templates/head.php"; ?>
		<link rel="stylesheet" type="text/css" href="<?php echo asset('css/home.css'); ?>" />
	</head>

	<body>

	<div id="container">
	<?php include "templates/nav.php";?>

	<div class="index-profile clickable" onclick="document.location.href = 'profile.php';">
      <img class="index-profile-picture" src="<?php echo asset('res/icons/person-circle-outline.svg'); ?>" alt="">

      <div class="content">
          <h4 class="index-name"><?php echo htmlspecialchars($_SESSION['username']); ?></h4>
          <h4 class="index-money">Solde : <?php echo htmlspecialchars($_SESSION['credit']); ?> €</h4>
      </div>
  </div>

	<div id="home" class="default-linked-section linked-section">
		<!-- Identification de l'étudiant -->

        <!-- Evénéments à promouvoir ou des rappels! Exemple : mardi/jeudi viennoiseries, wei, etc -->
        <?php if(count($events) != 0) { ?>

		<div class="sub-categories carousel slide carousel-dark" data-ride="carousel" id="event">
			<h4 class="sub-categories-title">Evénements</h4><span class="menuspan" id="span-event"></span>

            <!-- Indicators -->
            <ul class="carousel-indicators">
                <?php
                for ($i = 0; $i < count($events); $i++) {
                    echo ($i == 0) ? '<li data-target="#event" data-slide-to="0" class="active"></li>' :
                        '<li data-target="#event" data-slide-to="'. $i .'"></li>';
                }
                ?>
            </ul>

            <!-- The slideshow -->
            <div class="carousel-inner">
                <?php
                    foreach($events as $i => $event) {
                        echo ($i == 0) ? '<div class="carousel-item active">' : '<div class="carousel-item">';

                        // Only the first picture is needed to show the page
                        echo '<img src="' . asset('res/images/events/' . $event['image']) . '" alt="' . htmlspecialchars($event['name']) . '"'
                            . ($i == 0 ? '' : ' loading="lazy"') . ' decoding="async">';
                        echo '</div>';
                    }
                ?>
            </div>

          <!-- Left and right controls -->
          <a class="carousel-control-prev" href="#event" data-slide="prev">
            <span class="carousel-control-prev-icon"></span>
          </a>
          <a class="carousel-control-next" href="#event" data-slide="next">
            <span class="carousel-control-next-icon"></span>
          </a>
		</div>


<?php
        }   // End of the if statement for the event(s)

		if(count($favorites) > 0) {
?>
		<!-- La liste de mes préférés! -->
		<div class="sub-categories">
			<h4 class="sub-categories-title">J'adore ça, donnez m'en plus!</h4><span class="menuspan" id="span-like"></span>

			<div class="favorites-items">
<?php
			foreach ($favorites as $favorite) {
				$image = asset('res/images/products/' . $favorite['image']);
?>
				<div title="<?php echo htmlspecialchars($favorite['name']); ?>" class="sub-presentation-card clickable" id="<?php echo (int) $favorite['id']; ?>" onclick="<?php echo showDetailsAction($favorite, $image); ?>">
					<img class="card-picture" src="<?php echo $image; ?>" decoding="async" alt="">
					<div class="content">
						<p class="card-name"><?php echo htmlspecialchars($favorite['name']); ?></p>
						<p class="card-subtitles"><?php echo htmlspecialchars(actualPrice($favorite)); ?>€</p>
					</div>
				</div>
<?php
			}
?>

			</div>

		</div>
<?php } ?>
		<!-- La répartition du shop avec mes 4 catégories -->

		<div class="sub-categories" id="categories-items">
			<h4 class="mt-3 sub-categories-title centered-text underline mx-auto" style="width: 80%">Catégories</h4>

			<div class="row">
                <div class="col">
				    <img class="w-100 h-auto rounded d-block clickable" src="<?php echo asset('res/images/categories/boissons_chaudes.webp'); ?>"
                         width="512" height="512" alt="Boissons chaudes" onclick="window.location = 'index.php#hot-drinks';">
                </div>
                <div class="col">
                    <img class="w-100 h-auto rounded d-block clickable" src="<?php echo asset('res/images/categories/boissons_froides.webp'); ?>"
                         width="512" height="512" alt="Boissons froides" onclick="window.location = 'index.php#cold-drinks';">
                </div>
            </div>
			<div class="row">
                <div class="col">
                    <img class="w-100 h-auto rounded d-block clickable" src="<?php echo asset('res/images/categories/snacks.webp'); ?>"
                         width="512" height="512" alt="Snacks" onclick="window.location = 'index.php#snacks';">
                </div>
                <div class="col">
                    <img class="w-100 h-auto rounded d-block clickable" src="<?php echo asset('res/images/categories/formules.webp'); ?>"
                         width="512" height="512" alt="Formules" onclick="window.location = 'index.php#formules';">
                </div>
			</div>
		</div>
	</div>

	<div id="shop">
		<div id="hot-drinks" class="linked-section">
			<div class="return-button clickable" onclick="window.location = 'index.php#';">
				<?php echo icon('back'); ?><p>Retour vers le menu</p>
			</div>

			<div class="header">
	            <h1>Les boissons chaudes</h1>
	        </div>

	        <?php displayCategory(0); ?>
		</div>
		<div id="cold-drinks" class="linked-section">
			<div class="return-button clickable" onclick="window.location = 'index.php#';">
				<?php echo icon('back'); ?><p>Retour vers le menu</p>
			</div>

			<div class="header">
	            <h1>Les boisons froides</h1>
	        </div>

	  	    <?php displayCategory(1); ?>
	  </div>
		<div id="snacks" class="linked-section">
			<div class="return-button clickable" onclick="window.location = 'index.php#';">
				<?php echo icon('back'); ?><p>Retour vers le menu</p>
			</div>

			<div class="header">
	            <h1>Les trucs à grignoter</h1>
            </div>

	   	    <?php displayCategory(2); ?>
		</div>
		<div id="formules" class="linked-section">
			<div class="return-button clickable" onclick="window.location = 'index.php#';">
				<?php echo icon('back'); ?><p>Retour vers le menu</p>
			</div>

			<div class="header">
	            <h1>Formules</h1>
	        </div>

            <?php displayCategory(3); ?>
		</div>
    </div>

	</div>

	<div class="modal fade" id="item-details">
		<div class="modal-dialog modal-dialog-centered">
			<div class="modal-content">
				<div class="modal-header">
					<h3 class="modal-title" id="item-details-name">Produit</h3>
					<button type="button" class="close" data-dismiss="modal">
          	<span>&times;</span>
        	</button>
				</div>
				<div class="modal-body p-4">
					<img id="item-details-src" class="img-fluid" onerror="cantLoadImg(this)" alt="">
					<hr>
					<h5>Prix à l'unité : <span id="item-details-price">0.4€</span> €</h5>

					<div class="container mt-4">
						<div class="row justify-content-around">
							<button id="item-details-remove" type="button" class="btn btn-primary btn-round" aria-label="Un de moins">
								<?php echo icon('minus'); ?>
							</button>
							<h4 id="item-details-quantity">1</h4>
							<button id="item-details-add" type="button" class="btn btn-primary btn-round" aria-label="Un de plus">
								<?php echo icon('plus'); ?>
							</button>
						</div>
						<div class="row justify-content-center">
							<button id="item-details-submit" type="button" class="btn btn-primary w-100 submit-rounded">Ajouter au panier pour <span id="item-details-total">0.4</span> €</button>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>

	<div class="modal fade" id="order-summary">
		<div class="modal-dialog modal-dialog-centered">
			<div class="modal-content">
				<div class="modal-header">
					<h3 class="modal-title">Panier</h3>
					<button type="button" class="close" data-dismiss="modal" onmouseup="toggleShop()">
          	            <span>&times;</span>
        	        </button>
				</div>
				<div class="modal-body p-4">
                    <form id="order-summary-form" method="post" action="lib/command.php">
						<div class="list-group-flush" id="order-summary-content">
						</div>
					</form>
					<h5 class="float-right mt-3 mr-2">Prix total : <span id="order-summary-total" class="font-weight-bold"></span> €</h5>

                    <button id="cancel-order" class="float-right mr-2 btn-outline-secondary btn-sm btn" onclick="cancelOrder()">Annuler la commande</button>

					<p id="order-progress" class="clearfix pt-3 mb-0 text-center font-weight-bold" style="display: none" role="status"></p>
                </div>
			</div>
		</div>
	</div>

	<div class="shoping-cart clickable">
		<div class="icon" onmouseup="toggleShop()">
			<span class="icon-inner" id="cart-icon"><?php echo icon('cart'); ?></span>
			<span class="cart-counter" id="cart-number-item"></span>
		</div>

		<div class="icon icon-check" id="check-icon" onmouseup="submitForm()">
			<span class="icon-inner"><?php echo icon('check'); ?></span>
		</div>
	</div>



<script src="<?php echo asset('js/linked_sections.js'); ?>"></script>
<script src="<?php echo asset('js/shopping.js'); ?>"></script>
<script src="<?php echo asset('js/status_message.js'); ?>"></script>
<script type="text/javascript">
	addStatusMessage('command', {
        'cacolac_1' : 'T\'as vraiment pris un cacolac ??!!!',
        'cacolac_2' : 'Cacolac = meilleure boisson <3',
        'success_order' : 'Commande passée avec succès !',
        'already_ordered' : 'Cette commande avait déjà été enregistrée lors d\'un essai précédent : elle n\'a été payée qu\'une seule fois. Vérifie dans « Mes Commandes ».',
        'database_error_1' : 'Il y a eu un problème avec la base de donnée ... (1) Rien n\'a été payé.',
        'database_error_2' : 'Il y a eu un problème avec la base de donnée ... (2) Rien n\'a été payé.',
        'not_enough_money' : 'Il semble que vous soyez trop pauvre ! Demandez à un.e barista de vous rajouter de l\'argent.',
        'invalid' : 'La commande contient un produit ou une quantité invalide ...',
        'empty_order' : 'Vous venez vraiment de passer une commande avec rien ?!! --\'',
        'session_expired' : 'Ta session a expiré : recharge la page pour te reconnecter. Rien n\'a été payé, ton panier est gardé.',
        'offline' : 'Impossible de joindre le serveur, la connexion est trop mauvaise. Ton panier est gardé : réessaie, la commande ne sera jamais payée deux fois.',
        'unexpected' : 'Le serveur a répondu de façon inattendue. La page va se recharger : ton panier est gardé, et la commande ne sera jamais payée deux fois.'
    })
</script>
</body>
</html>
<?php
	require_once('lib/backup.php');
	backupIfDue();
?>
