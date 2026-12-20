<?php

/**
 * Returns the last orders, of one user or of everybody, with their products, in 2 queries.
 * Each order: id, datetime, username, items (name, quantity, price, total) and total.
 * The prices are the current ones, at the rate of the user who ordered (member of the BDLC or not).
 */
function fetchOrders($mysqli, $user_id = null, $limit = 50) {
    $req = 'SELECT o.id, o.datetime, u.username, u.bdlc_member FROM orders o LEFT JOIN users u ON u.id = o.user_id';
    if($user_id !== null) $req .= ' WHERE o.user_id = ?';
    $req .= ' ORDER BY o.datetime DESC, o.id DESC LIMIT ?';

    $stmt = $mysqli->prepare($req);
    if($user_id !== null) $stmt->bind_param('ii', $user_id, $limit);
    else $stmt->bind_param('i', $limit);
    $stmt->execute();

    $orders = [];
    foreach($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $order) {
        $order['items'] = [];
        $order['total'] = 0;
        $orders[$order['id']] = $order;
    }
    if(!$orders) return [];

    $ids = array_keys($orders);
    $stmt = $mysqli->prepare('SELECT io.order_id, p.name, p.price, p.bdlc_price, io.quantity
        FROM item_orders io INNER JOIN products p ON io.product_id = p.id
        WHERE io.order_id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')
        ORDER BY io.id');
    $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
    $stmt->execute();

    foreach($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $item) {
        $order = &$orders[$item['order_id']];
        $price = $order['bdlc_member'] ? $item['bdlc_price'] : $item['price'];
        $total = $price * $item['quantity'];

        $order['items'][] = ['name' => $item['name'], 'quantity' => $item['quantity'], 'price' => $price, 'total' => $total];
        $order['total'] += $total;
        unset($order);
    }

    return array_values($orders);
}

/**
 * "Il y a 3 heures" ...
 */
function timeAgo($datetime) {
    $time_delta = date_diff(new DateTime($datetime), new DateTime(date('Y-m-d H:i:s')), true);
    $days = $time_delta->days;

    if($days > 1) return 'Il y a ' . $days . ' jours';
    if($days == 1) return 'Il y a 1 jour';
    if($time_delta->h > 1) return 'Il y a ' . $time_delta->h . ' heures';
    if($time_delta->h == 1) return 'Il y a 1 heure';
    if($time_delta->i > 1) return 'Il y a ' . $time_delta->i . ' minutes';
    if($time_delta->i == 1) return 'Il y a 1 minute';
    return 'Il y a quelques secondes';
}

?>
