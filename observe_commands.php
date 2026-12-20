<?php
    
    session_start();

    require_once('lib/redirect.php');
    auth_level(1);
?>

<!DOCTYPE html>
<html>
<head>
    <?php include('templates/head.php') ?>
    <?php include('templates/administrate_includes.php') ?>

    <title>Voir les commandes</title>

    <link rel="stylesheet" type="text/css" href="<?php echo asset('css/administrate.css'); ?>">
</head>
<body>

    <?php include('templates/nav.php') ?>

    <main>
        <div class="">

            <h2 class="text-center">Historique des commandes</h2>
            <div id="accordion">
<?php

    // Include the database connection file
    require_once('lib/connect.php');

    // Connect to the database
    if(!$mysqli = connectToDatabase()) {
        echo '<small class="text-danger">Error : '. $mysqli->error .'</small>';
        exit();
    }

    require_once('lib/orders.php');

    // 2 queries for the 50 orders, instead of 2 per order
    foreach(fetchOrders($mysqli, null) as $order) {
        $order_id = (int) $order['id'];
        $name = htmlspecialchars($order['username'] ?? 'Inconnu.e');
        $date_message = timeAgo($order['datetime']);
        $total_price = $order['total'];
        $product_rows = $order['items'];

        // Display the head of the order
?>

                <div class="card">
                    <div class="card-header" id="heading<?php echo $order_id; ?>">
                        <div class="sortable" data-toggle="collapse" data-target="#collapse<?php echo $order_id; ?>">
                            <p class="mb-0">
                                <span class="badge badge-secondary mr-1">#<?php echo $order_id; ?></span>
                                par <?php echo $name; ?> : <b><?php echo number_format($total_price, 2); ?> €</b>
                            </p>
                            <small class=""><?php echo $date_message; ?></small>
                        </div>
                    </div>
                    <div id="collapse<?php echo $order_id; ?>" class="collapse pl-4 pr-4" aria-labelledby="heading<?php echo $order_id; ?>" data-parent="#accordion">
                        <table class="table table-sm">
                            <tr>
                                <th>Nom</th>
                                <th>Quantité</th>
                                <th>Prix à l'unité</th>
                                <th>Prix total</th>
                            </tr>
<?php        
        foreach ($product_rows as $row) {
        // Add each products
?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['name']); ?></td>
                                <td><?php echo $row['quantity']; ?></td>
                                <td><?php echo number_format($row['price'], 2); ?> €</td>
                                <td><?php echo number_format($row['total'], 2); ?> €</td>
                            </tr>
<?php
        }
?>
                        </table>
                    </div>
                </div>
<?php
    }
?>
            </div>                  
        </div>
    </main>
</body>
</html>