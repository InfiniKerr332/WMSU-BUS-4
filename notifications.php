<?php
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/email_config.php';
require_once __DIR__ . '/functions.php';

/**
 * Create a notification in the database
 */
function create_notification($user_id, $type, $title, $message, $link = null) {
    try {
        $db = new Database();
        $conn = $db->connect();
        
        if ($user_id === null) {
            // Send to all admins
            $stmt = $conn->prepare("SELECT id FROM users WHERE role = 'admin'");
            $stmt->execute();
            $admins = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            foreach ($admins as $admin_id) {
                $insert_stmt = $conn->prepare("INSERT INTO notifications (user_id, type, title, message, link) VALUES (?, ?, ?, ?, ?)");
                $insert_stmt->execute([$admin_id, $type, $title, $message, $link]);
            }
        } else {
            $stmt = $conn->prepare("INSERT INTO notifications (user_id, type, title, message, link) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$user_id, $type, $title, $message, $link]);
        }
        
        return true;
    } catch (Exception $e) {
        error_log("Notification creation failed: " . $e->getMessage());
        return false;
    }
}

/**
 * Get unread notifications for a user
 */
function get_unread_notifications($user_id) {
    try {
        $db = new Database();
        $conn = $db->connect();
        
        $stmt = $conn->prepare("
            SELECT * FROM notifications 
            WHERE user_id = ? AND is_read = 0 
            AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            ORDER BY created_at DESC
            LIMIT 10
        ");
        $stmt->execute([$user_id]);
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Exception $e) {
        error_log("Failed to fetch notifications: " . $e->getMessage());
        return [];
    }
}

/**
 * Get unread notification count
 */
function get_unread_count($user_id) {
    try {
        $db = new Database();
        $conn = $db->connect();
        
        $stmt = $conn->prepare("
            SELECT COUNT(*) as count FROM notifications 
            WHERE user_id = ? AND is_read = 0
            AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        ");
        $stmt->execute([$user_id]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return (int)($result['count'] ?? 0);
    } catch (Exception $e) {
        error_log("Failed to get notification count: " . $e->getMessage());
        return 0;
    }
}

/**
 * Mark notification as read
 */
function mark_notification_read($notification_id) {
    try {
        $db = new Database();
        $conn = $db->connect();
        
        $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE id = ?");
        $stmt->execute([$notification_id]);
        
        return true;
    } catch (Exception $e) {
        error_log("Failed to mark notification as read: " . $e->getMessage());
        return false;
    }
}

/**
 * Mark all notifications as read for a user
 */
function mark_all_notifications_read($user_id) {
    try {
        $db = new Database();
        $conn = $db->connect();
        
        $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$user_id]);
        
        return true;
    } catch (Exception $e) {
        error_log("Failed to mark all as read: " . $e->getMessage());
        return false;
    }
}

/**
 * Delete old notifications (older than 7 days)
 */
function cleanup_old_notifications() {
    try {
        $db = new Database();
        $conn = $db->connect();
        
        $stmt = $conn->prepare("DELETE FROM notifications WHERE created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)");
        $stmt->execute();
        
        return true;
    } catch (Exception $e) {
        error_log("Cleanup failed: " . $e->getMessage());
        return false;
    }
}

// ============================================
// NOTIFICATION EVENTS - SHORT TEMPLATES
// ============================================

/**
 * Notify admin of new reservation request
 */
function notify_new_reservation($reservation_id, $user_name, $reservation_date) {
    $first_name = get_first_name($user_name);
    
    $title = "New Reservation from $first_name";
    $message = "Pending for " . format_date($reservation_date);
    $link = "admin/reservations.php?view=$reservation_id";
    create_notification(null, 'reservation', $title, $message, $link);
}

/**
 * Notify admin of new user registration
 */
function notify_new_registration($user_id, $user_name, $user_email) {
    $first_name = get_first_name($user_name);
    
    $title = "New User: $first_name";
    $message = "Email verified - Awaiting approval";
    $link = "admin/users.php?view=$user_id";
    create_notification(null, 'approval', $title, $message, $link);
    
    // Email to admin
    $email_content = "
        <p>Hello Admin,</p>
        <p><strong>$first_name</strong> just verified their email.</p>
        <p><strong>Email:</strong> $user_email</p>
        <p><a href='" . SITE_URL . "admin/users.php?view=$user_id'>Review Account</a></p>
    ";
    
    send_email(ADMIN_EMAIL, "New User Verification - $first_name", $email_content);
}

/**
 * Notify user of account approval
 */
function notify_account_approved($user_id, $user_name, $user_email) {
    $first_name = get_first_name($user_name);
    
    $title = "✅ Account Approved";
    $message = "You can now login and make reservations";
    $link = "login.php";
    create_notification($user_id, 'approval', $title, $message, $link);
    
    $email_content = "
        <p>Hello $first_name,</p>
        <p>Your account has been <strong>approved!</strong></p>
        <p>You can now login and start making bus reservations.</p>
        <p><a href='" . SITE_URL . "login.php'>Login Now</a></p>
    ";
    
    send_email($user_email, "Account Approved", $email_content);
}

/**
 * Notify user of account rejection
 */
function notify_account_rejected($user_id, $user_name, $user_email, $reason) {
    $first_name = get_first_name($user_name);
    
    $email_content = "
        <p>Hello $first_name,</p>
        <p>Unfortunately, your account registration was <strong>not approved.</strong></p>
        <p><strong>Reason:</strong> $reason</p>
        <p>Please contact admin at " . ADMIN_EMAIL . " for assistance.</p>
    ";
    
    send_email($user_email, "Account Status Update", $email_content);
}

/**
 * Notify user of reservation approval
 */
function notify_reservation_approved($reservation) {
    $first_name = get_first_name($reservation['user_name']);
    
    $title = "✅ Reservation Approved";
    $message = format_date($reservation['reservation_date']) . " - " . substr($reservation['destination'], 0, 30);
    $link = "student/my_reservations.php?view=" . $reservation['id'];
    create_notification($reservation['user_id'], 'approval', $title, $message, $link);
    
    $return_info = '';
    if (!empty($reservation['return_date'])) {
        $return_info = "<p><strong>Return:</strong> " . format_date($reservation['return_date']) . " at " . format_time($reservation['return_time']) . "</p>";
    }
    
    $email_content = "
        <p>Hello $first_name,</p>
        <p>Your bus reservation has been <strong>approved!</strong></p>
        <p><strong>Departure:</strong> " . format_date($reservation['reservation_date']) . " at " . format_time($reservation['reservation_time']) . "</p>
        $return_info
        <p><strong>Bus:</strong> " . htmlspecialchars($reservation['bus_name']) . "</p>
        <p><strong>Driver:</strong> " . htmlspecialchars($reservation['driver_name']) . "</p>
        <p><strong>Destination:</strong> " . htmlspecialchars($reservation['destination']) . "</p>
        <p><a href='" . SITE_URL . "student/my_reservations.php'>View Reservation</a></p>
    ";
    
    send_email($reservation['email'], "Reservation Approved", $email_content);
}

/**
 * Notify user of reservation rejection
 */
function notify_reservation_rejected($reservation, $reason) {
    $first_name = get_first_name($reservation['user_name']);
    
    $title = "❌ Reservation Not Approved";
    $message = format_date($reservation['reservation_date']) . " - " . $reason;
    $link = "student/reserve.php";
    create_notification($reservation['user_id'], 'rejection', $title, $message, $link);
    
    $email_content = "
        <p>Hello $first_name,</p>
        <p>Your reservation for " . format_date($reservation['reservation_date']) . " was <strong>not approved.</strong></p>
        <p><strong>Reason:</strong> $reason</p>
        <p><a href='" . SITE_URL . "student/reserve.php'>Make Another Reservation</a></p>
    ";
    
    send_email($reservation['email'], "Reservation Update", $email_content);
}

/**
 * Send 24-hour trip reminder
 */
function send_trip_reminders() {
    try {
        $db = new Database();
        $conn = $db->connect();
        
        $stmt = $conn->prepare("
            SELECT r.*, u.name as user_name, u.email, b.bus_name, d.name as driver_name, d.contact_no as driver_contact
            FROM reservations r
            LEFT JOIN users u ON r.user_id = u.id
            LEFT JOIN buses b ON r.bus_id = b.id
            LEFT JOIN drivers d ON r.driver_id = d.id
            WHERE r.status = 'approved'
            AND r.reminder_sent = 0
            AND r.reservation_date BETWEEN DATE_ADD(NOW(), INTERVAL 23 HOUR) AND DATE_ADD(NOW(), INTERVAL 25 HOUR)
        ");
        $stmt->execute();
        $reservations = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($reservations as $res) {
            $first_name = get_first_name($res['user_name']);
            
            $title = "⏰ Trip Tomorrow!";
            $message = "Your trip to " . substr($res['destination'], 0, 30) . " is tomorrow";
            $link = "student/my_reservations.php?view=" . $res['id'];
            create_notification($res['user_id'], 'reminder', $title, $message, $link);
            
            $email_content = "
                <p>Hello $first_name,</p>
                <p>This is a reminder: Your bus trip is <strong>TOMORROW!</strong></p>
                <p><strong>Date:</strong> " . format_date($res['reservation_date']) . "</p>
                <p><strong>Time:</strong> " . format_time($res['reservation_time']) . "</p>
                <p><strong>Destination:</strong> " . htmlspecialchars($res['destination']) . "</p>
                <p><strong>Bus:</strong> " . htmlspecialchars($res['bus_name']) . "</p>
                <p><strong>Driver:</strong> " . htmlspecialchars($res['driver_name']) . "</p>
                <p>Please arrive 15 minutes early at WMSU Campus.</p>
            ";
            
            send_email($res['email'], "Trip Reminder - Tomorrow!", $email_content);
            
            $update_stmt = $conn->prepare("UPDATE reservations SET reminder_sent = 1 WHERE id = ?");
            $update_stmt->execute([$res['id']]);
        }
        
        return true;
    } catch (Exception $e) {
        error_log("Failed to send reminders: " . $e->getMessage());
        return false;
    }
}

/**
 * Auto-reject overdue pending reservations
 */
function auto_reject_overdue_reservations() {
    try {
        $db = new Database();
        $conn = $db->connect();
        
        $stmt = $conn->prepare("
            SELECT r.*, u.name as user_name, u.email
            FROM reservations r
            LEFT JOIN users u ON r.user_id = u.id
            WHERE r.status = 'pending'
            AND TIMESTAMPDIFF(HOUR, NOW(), CONCAT(r.reservation_date, ' ', r.reservation_time)) < 72
        ");
        $stmt->execute();
        $overdue = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($overdue as $res) {
            $reject_reason = "Not approved within 72-hour deadline";
            $update_stmt = $conn->prepare("UPDATE reservations SET status = 'rejected', admin_remarks = ? WHERE id = ?");
            $update_stmt->execute([$reject_reason, $res['id']]);
            
            notify_reservation_rejected($res, $reject_reason);
            
            $first_name = get_first_name($res['user_name']);
            create_notification(null, 'rejection', "Auto-Rejected: $first_name", "Missed 72-hour deadline", "admin/reservations.php?view=" . $res['id']);
        }
        
        return count($overdue);
    } catch (Exception $e) {
        error_log("Auto-reject failed: " . $e->getMessage());
        return 0;
    }
}