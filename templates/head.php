<meta charset="utf-8"/>
<meta lang="fr"/>

<!-- Favicons -->
<link rel="apple-touch-icon" sizes="57x57" href="res/favicon/apple-icon-57x57.png">
<link rel="apple-touch-icon" sizes="60x60" href="res/favicon/apple-icon-60x60.png">
<link rel="apple-touch-icon" sizes="72x72" href="res/favicon/apple-icon-72x72.png">
<link rel="apple-touch-icon" sizes="76x76" href="res/favicon/apple-icon-76x76.png">
<link rel="apple-touch-icon" sizes="114x114" href="res/favicon/apple-icon-114x114.png">
<link rel="apple-touch-icon" sizes="120x120" href="res/favicon/apple-icon-120x120.png">
<link rel="apple-touch-icon" sizes="144x144" href="res/favicon/apple-icon-144x144.png">
<link rel="apple-touch-icon" sizes="152x152" href="res/favicon/apple-icon-152x152.png">
<link rel="apple-touch-icon" sizes="180x180" href="res/favicon/apple-icon-180x180.png">
<link rel="icon" type="image/png" sizes="192x192"  href="res/favicon/android-icon-192x192.png">
<link rel="icon" type="image/png" sizes="32x32" href="res/favicon/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="96x96" href="res/favicon/favicon-96x96.png">
<link rel="icon" type="image/png" sizes="16x16" href="res/favicon/favicon-16x16.png">
<link rel="manifest" href="res/favicon/manifest.json">
<meta name="msapplication-TileColor" content="#eb5757">
<meta name="msapplication-TileImage" content="res/favicon/ms-icon-144x144.png">
<meta name="theme-color" content="#eb5757">

<!--Responsive Web Design-->
<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">

<!--Description's project-->
<meta name="description" content="Site web de la KFet (ENSIM)">
<meta name="author" content="Tom De Pasquale, Aksel Vaillant">

<!--General Librairies-->
<?php
	// Every file is local and versioned, so the browser keeps it and does not ask again (.htaccess).
	// Font Awesome came from another server, which cost one more connection on a bad network: see icon() in lib/asset.php
	require_once(__DIR__ . '/../lib/asset.php');
?>
	<!-- jQuery library v3.5.1 -->
	<script src="<?php echo asset('plugins/jQuery-3.5.1/jquery.min.js'); ?>"></script>

	<!-- Popper JS v1.16 -->
	<script src="<?php echo asset('plugins/Popper-1.16/popper.min.js'); ?>"></script>

	<!-- Bootstrap 4 -->
	<link rel="stylesheet" href="<?php echo asset('plugins/Bootstrap-4.5.2/css/bootstrap.min.css'); ?>">
	<script src="<?php echo asset('plugins/Bootstrap-4.5.2/js/bootstrap.min.js'); ?>"></script>

	<!--Contains our CSS with the menu, buttons, etc-->
	<link rel="stylesheet" type="text/css" href="<?php echo asset('css/theme.css'); ?>" />
	<link rel="stylesheet" type="text/css" href="<?php echo asset('css/typography.css'); ?>" />
	<link rel="stylesheet" type="text/css" href="<?php echo asset('css/global.css'); ?>" />
