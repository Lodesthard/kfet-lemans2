<?php

    session_start();

    // The user must be connected
    require_once('redirect.php');
    auth_level(0);

    require_once('connect.php');
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);  // Any database error throws an exception

    /**
     * Goes back to the home page with a status message, then stops the script.
     */
    function endCommand($status) {
        header('Location: ../index.php?command_status=' . $status);
        exit();
    }

    $user_id = $_SESSION['id'];

    // Get the quantity of each product, the form sends them as product id => quantity
    $quantities = [];
    foreach($_POST as $id => $quantity) {
        $quantity = filter_var($quantity, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if(!is_int($id) || $quantity === false) endCommand('invalid');

        $quantities[$id] = $quantity;
    }

    if(count($quantities) == 0) endCommand('empty_order');

    // Calculate the total price and remove it from the account
    try {
        $mysqli = connectToDatabase();

        $product_ids = array_keys($quantities);
        $marks = implode(', ', array_fill(0, count($product_ids), '?'));
        $stmt = $mysqli->prepare('SELECT id, price, bdlc_price FROM products WHERE id IN (' . $marks . ')');
        $stmt->bind_param(str_repeat('i', count($product_ids)), ...$product_ids);
        $stmt->execute();
        $products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        // A product of the cart does not exist
        if(count($products) != count($quantities)) endCommand('invalid');

        // In cents, to avoid the rounding errors of floats
        $total_price = 0;
        foreach($products as $product) {
            $price = ($_SESSION['bdlc_member']) ? $product['bdlc_price'] : $product['price'];
            $total_price += (int) round($price * 100) * $quantities[$product['id']];
        }

        // The total is too big to be an integer
        if(!is_int($total_price)) endCommand('invalid');

        // Check the credit and remove the money in a single request, so two simultaneous orders can't spend it twice
        if($total_price > 0) {
            $stmt = $mysqli->prepare('UPDATE users SET credit = credit - ? / 100 WHERE id = ? AND credit * 100 >= ?');
            $stmt->bind_param('iii', $total_price, $user_id, $total_price);
            $stmt->execute();
            if($stmt->affected_rows == 0) endCommand('not_enough_money');
        }
    } catch(mysqli_sql_exception $e) {
        error_log($e);
        endCommand('database_error_1');
    }

    // Save the order
    // The tables use MyISAM, which has no transactions: if something fails, everything must be cancelled by hand
    $order_id = null;
    try {
        $datetime = date('Y-m-d H:i:s');
        $stmt = $mysqli->prepare('INSERT INTO orders (user_id, datetime) VALUES (?, ?)');
        $stmt->bind_param('is', $user_id, $datetime);
        $stmt->execute();
        $order_id = $mysqli->insert_id;

        $stmt = $mysqli->prepare('INSERT INTO item_orders (order_id, product_id, quantity) VALUES (?, ?, ?)');
        foreach($quantities as $id => $quantity) {
            $stmt->bind_param('iii', $order_id, $id, $quantity);
            $stmt->execute();
        }
    } catch(mysqli_sql_exception $e) {
        error_log($e);

        try {
            // Give the money back first
            $stmt = $mysqli->prepare('UPDATE users SET credit = credit + ? / 100 WHERE id = ?');
            $stmt->bind_param('ii', $total_price, $user_id);
            $stmt->execute();

            if($order_id !== null) {
                $mysqli->query('DELETE FROM orders WHERE id = ' . (int) $order_id);
                $mysqli->query('DELETE FROM item_orders WHERE order_id = ' . (int) $order_id);
            }
        } catch(mysqli_sql_exception $e) {
            error_log('Could not cancel the order of the user ' . $user_id . ' (' . $total_price . ' cents): ' . $e);
        }

        endCommand('database_error_2');
    }

    // Check if a cacolac was purchased (id = 17)
    // This is only a joke :)
    if(isset($quantities[17])) endCommand(rand(0, 1) == 1 ? 'cacolac_1' : 'cacolac_2');

    endCommand('success_order');
?>
