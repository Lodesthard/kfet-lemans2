<?php

/**
 * Returns the products the user ordered the most in their last 50 orders, most ordered first.
 */
function getFavorites($mysqli, $user_id, $limit = 5) {
    $stmt = $mysqli->prepare('SELECT p.id, p.image, p.name, p.price, p.bdlc_price, SUM(io.quantity) AS total
        FROM (SELECT id FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 50) o
        JOIN item_orders io ON io.order_id = o.id
        JOIN products p ON p.id = io.product_id
        GROUP BY p.id, p.image, p.name, p.price, p.bdlc_price
        ORDER BY total DESC, p.id
        LIMIT ?');
    $stmt->bind_param('ii', $user_id, $limit);
    $stmt->execute();

    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
?>
