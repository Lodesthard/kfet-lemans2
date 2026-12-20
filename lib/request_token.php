<?php

/*
 * With a bad connection, the same order or recharge can reach the server twice: the answer is lost and the
 * phone sends it again, or someone taps twice. Each form carries a random token, recorded in the same
 * transaction as the payment: a token that is already recorded means the request was already done.
 */

function newRequestToken() {
    return bin2hex(random_bytes(16));
}

function isValidRequestToken($token) {
    return is_string($token) && preg_match('/^[0-9a-f]{32}$/', $token) === 1;
}

/**
 * Records the token, inside the transaction of the payment. Returns false if it was already recorded.
 */
function claimRequestToken($mysqli, $token, $user_id) {
    try {
        $now = date('Y-m-d H:i:s');
        $stmt = $mysqli->prepare('INSERT INTO processed_requests (token, user_id, created_at) VALUES (?, ?, ?)');
        $stmt->bind_param('sis', $token, $user_id, $now);
        $stmt->execute();
    } catch(mysqli_sql_exception $e) {
        if($e->getCode() == 1062) return false;     // Duplicate entry: already done

        // The table should be created by lib/schema.php: better to take the order without protection than to refuse it
        if($e->getCode() == 1146) {
            error_log('processed_requests is missing, check the structure of the database: ' . $e->getMessage());
            return true;
        }
        throw $e;
    }

    // A token is useless once nobody can send its request again
    if(mt_rand(1, 100) == 1) {
        $limit = date('Y-m-d H:i:s', time() - 30 * 86400);
        $stmt = $mysqli->prepare('DELETE FROM processed_requests WHERE created_at < ?');
        $stmt->bind_param('s', $limit);
        $stmt->execute();
    }

    return true;
}

?>
