<?php

    session_start();

    // The user must be connected
    require_once('redirect.php');
    auth_level(0);

    require_once('connect.php');
    require_once('request_token.php');
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);  // Any database error throws an exception

    /**
     * Answers with the status, then stops the script. js/shopping.js sends the order in the background and
     * reads JSON. Without JavaScript, the form is posted normally and goes back to the home page.
     */
    function endCommand($status, $credit = null) {
        while(ob_get_level() > 0) ob_end_clean();

        if(strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') == 'xmlhttprequest') {
            header('Content-Type: application/json');
            header('Cache-Control: no-store');
            echo json_encode(['status' => $status, 'credit' => $credit]);
        } else {
            header('Location: ../index.php?command_status=' . $status);
        }
        exit();
    }

    /**
     * Returns the credit of the user, and updates the one of the session.
     */
    function getCredit($mysqli, $user_id) {
        try {
            $stmt = $mysqli->prepare('SELECT credit FROM users WHERE id = ?');
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $credit = $stmt->get_result()->fetch_row()[0] ?? null;
            if($credit !== null) $_SESSION['credit'] = $credit;
            return $credit;
        } catch(mysqli_sql_exception $e) {
            return null;
        }
    }

    if($_SERVER['REQUEST_METHOD'] != 'POST') endCommand('invalid');

    $user_id = $_SESSION['id'];

    // Sent again when the answer was lost: the order must only be paid once
    $token = $_POST['request_token'] ?? null;
    if(!isValidRequestToken($token)) endCommand('invalid');

    // Get the quantity of each product, the form sends them as items[product id] = quantity
    $quantities = [];
    $items = $_POST['items'] ?? [];
    if(!is_array($items)) endCommand('invalid');
    foreach($items as $id => $quantity) {
        $quantity = filter_var($quantity, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if(!is_int($id) || $quantity === false) endCommand('invalid');

        $quantities[$id] = $quantity;
    }

    if(count($quantities) == 0) endCommand('empty_order');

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
    } catch(mysqli_sql_exception $e) {
        error_log($e);
        endCommand('database_error_1');
    }

    // Everything in one transaction: the token, the payment and the order are saved together or not at all
    try {
        $mysqli->begin_transaction();

        if(!claimRequestToken($mysqli, $token, $user_id)) {
            $mysqli->rollback();
            endCommand('already_ordered', getCredit($mysqli, $user_id));
        }

        // Check the credit and remove the money in a single request, so two simultaneous orders can't spend it twice
        if($total_price > 0) {
            $stmt = $mysqli->prepare('UPDATE users SET credit = credit - ? / 100 WHERE id = ? AND credit * 100 >= ?');
            $stmt->bind_param('iii', $total_price, $user_id, $total_price);
            $stmt->execute();
            if($stmt->affected_rows == 0) {
                $mysqli->rollback();
                endCommand('not_enough_money', getCredit($mysqli, $user_id));
            }
        }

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

        $mysqli->commit();
    } catch(mysqli_sql_exception $e) {
        error_log($e);
        try {
            $mysqli->rollback();
        } catch(mysqli_sql_exception $e) {
            error_log($e);
        }
        endCommand('database_error_2');
    }

    $credit = getCredit($mysqli, $user_id);

    // Check if a cacolac was purchased (id = 17)
    // This is only a joke :)
    if(isset($quantities[17])) endCommand(rand(0, 1) == 1 ? 'cacolac_1' : 'cacolac_2', $credit);

    endCommand('success_order', $credit);

?>
