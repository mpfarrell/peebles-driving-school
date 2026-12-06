<?php
// ============================================================================
// send-message.php — Contact Form Mailer & Instructor Router
//
// STRUCTURE:
//   1. Instructor Routing Table (Update when adding/removing an instructor)
//   2. Redirect & Header-Sanitisation Helpers
//   3. Request Validation & Spam Honeypot Check
//   4. Email Assembly & Delivery
// ============================================================================

// ============================================================================
// 1. Instructor Routing Table
//    HOW TO EDIT: Add or remove entries matching the `id` keys in js/instructors.js.
// ============================================================================
$INSTRUCTOR_ROUTES = [
    'ian' => [
        'name'  => 'Ian Cross',
        'email' => 'ian@peeblesdrivingschool.com',
    ],
    'martin' => [
        'name'  => 'Martin Farrell',
        'email' => 'tweedvalleycarservices@gmail.com',
    ],
];

// Fallback key if an unrecognised or retired instructor ID is submitted
$FALLBACK_INSTRUCTOR = 'ian';
$RETURN_PAGE         = 'contact-us.html';

// ============================================================================
// 2. Helper Functions
// ============================================================================
function bounce_back(string $query): void {
    global $RETURN_PAGE;
    header('Location: ' . $RETURN_PAGE . $query, true, 303);
    exit;
}

/**
 * Strip CR/LF sequences to prevent email header injection.
 */
function one_line($value): string {
    return trim(str_replace(["\r", "\n", "%0a", "%0d"], ' ', (string)$value));
}

// ============================================================================
// 3. Request Validation & Anti-Spam Checks
// ============================================================================
if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    bounce_back('');
}

// Honeypot: real visitors never fill this hidden field
if (!empty($_POST['website'])) {
    bounce_back('?sent=1');
}

$name    = one_line($_POST['name'] ?? '');
$email   = one_line($_POST['email'] ?? '');
$phone   = one_line($_POST['phone'] ?? '');
$message = trim((string)($_POST['message'] ?? ''));
$who     = (string)($_POST['instructor'] ?? $FALLBACK_INSTRUCTOR);

if ($name === '' || $message === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    bounce_back('?error=1');
}

if (!isset($INSTRUCTOR_ROUTES[$who])) {
    $who = $FALLBACK_INSTRUCTOR;
}

// ============================================================================
// 4. Email Assembly & Delivery
// ============================================================================
$recipient = $INSTRUCTOR_ROUTES[$who];
$subject   = 'Website enquiry: ' . $name . ' to ' . $recipient['name'];

$body = "New message from the Peebles Driving School website\n\n"
      . "Send to:   " . $recipient['name'] . "\n"
      . "Name:      " . $name . "\n"
      . "Email:     " . $email . "\n"
      . "Phone:     " . ($phone !== '' ? $phone : '(not given)') . "\n\n"
      . $message . "\n";

$headers = "From: Peebles Driving School website <no-reply@peeblesdrivingschool.com>\r\n"
         . "Reply-To: " . $name . " <" . $email . ">\r\n"
         . "Content-Type: text/plain; charset=UTF-8";

$sent = @mail($recipient['email'], $subject, $body, $headers);

bounce_back($sent ? '?sent=1' : '?error=1');