<?php
/**
 * Cancel Reservation Handler
 *
 * Receives a POST from my_reservations.php and cancels the specified reservation.
 *
 * Business rules:
 *  - The reservation must belong to the currently logged-in user.
 *  - Only Pending and Approved reservations can be cancelled.
 *  - If status is Pending  → set status to Cancelled only.
 *  - If status is Approved → set status to Cancelled AND increase available_copies by 1.
 *  - Both database updates are wrapped in a transaction for data consistency.
 */

require_once __DIR__ . '/../includes/auth_check.php';

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /TWT6223_Project/reservations/my_reservations.php');
    exit();
}

require_once __DIR__ . '/../config/database.php';

$reservationId = isset($_POST['reservation_id']) ? (int)$_POST['reservation_id'] : 0;
$userId        = (int)$_SESSION['user_id'];

if ($reservationId <= 0) {
    $_SESSION['flash_error'] = 'Invalid reservation.';
    header('Location: /TWT6223_Project/reservations/my_reservations.php');
    exit();
}

// --- Fetch the reservation, confirming it belongs to this user ---
$stmt = $conn->prepare(
    "SELECT r.reservation_id, r.user_id, r.book_id, r.reservation_status, b.book_title
     FROM reservations r
     JOIN books b ON r.book_id = b.book_id
     WHERE r.reservation_id = ? AND r.user_id = ?"
);
$stmt->bind_param("ii", $reservationId, $userId);
$stmt->execute();
$reservation = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$reservation) {
    // Either not found or doesn't belong to this user
    $_SESSION['flash_error'] = 'Reservation not found or access denied.';
    header('Location: /TWT6223_Project/reservations/my_reservations.php');
    exit();
}

$status = $reservation['reservation_status'];
$bookId = (int)$reservation['book_id'];

// --- Only Pending and Approved can be cancelled ---
if (!in_array($status, ['Pending', 'Approved'], true)) {
    $_SESSION['flash_error'] = 'This reservation can no longer be cancelled (status: ' . $status . ').';
    header('Location: /TWT6223_Project/reservations/my_reservations.php');
    exit();
}

// --- Perform cancellation inside a transaction ---
$conn->begin_transaction();

try {
    $cancelledDate = date('Y-m-d H:i:s');

    // Update reservation status to Cancelled
    $updateStmt = $conn->prepare(
        "UPDATE reservations
         SET reservation_status = 'Cancelled', cancelled_date = ?
         WHERE reservation_id = ?"
    );
    $updateStmt->bind_param("si", $cancelledDate, $reservationId);
    $updateStmt->execute();
    $updateStmt->close();

    // If the reservation was already Approved, the book copy was "held",
    // so we need to release it back by increasing available_copies.
    if ($status === 'Approved') {
        $copyStmt = $conn->prepare(
            "UPDATE books SET available_copies = available_copies + 1 WHERE book_id = ?"
        );
        $copyStmt->bind_param("i", $bookId);
        $copyStmt->execute();
        $copyStmt->close();
    }

    // All good — commit both updates together
    $conn->commit();
    $_SESSION['flash_success'] = 'Reservation for "' . $reservation['book_title'] . '" has been cancelled.';

} catch (Exception $e) {
    // Something went wrong — roll back so no partial changes are saved
    $conn->rollback();
    $_SESSION['flash_error'] = 'Cancellation failed. Please try again later.';
}

$conn->close();
header('Location: /TWT6223_Project/reservations/my_reservations.php');
exit();
