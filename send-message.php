<?php
/**
 * Contact form handler for Peebles Driving School.
 *
 * Requires PHP (standard on cPanel hosting). The form on contact-us.html posts here.
 * The visitor picks an instructor; this routes to that instructor's address.
 */

// ----------------------------------------------------------------- recipients
// The two dropdown choices deliver to these two addresses.
$RECIPIENTS = array(
    'ian'    => 'ian@peeblesdrivingschool.com',
    'martin' => 'tweedvalleycarservices@gmail.com',
);
$LABELS = array(
    'ian'    => 'Ian Cross',
    'martin' => 'Martin Farrell',
);

$RETURN = 'contact-us.html';

function bounce_back($query) {
    global $RETURN;
    header('Location: ' . $RETURN . $query, true, 303);
    exit;
}

/** Strip CR/LF so nothing can be injected into mail headers. */
function one_line($value) {
    return trim(str_replace(array("\r", "\n", "%0a", "%0d"), ' ', (string) $value));
}

// ----------------------------------------------------------------- input
if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    bounce_back('');
}

// Honeypot: a real visitor never fills this hidden field.
if (!empty($_POST['website'])) {
    bounce_back('?sent=1');
}

$name    = one_line(isset($_POST['name']) ? $_POST['name'] : '');
$email   = one_line(isset($_POST['email']) ? $_POST['email'] : '');
$phone   = one_line(isset($_POST['phone']) ? $_POST['phone'] : '');
$message = trim(isset($_POST['message']) ? (string) $_POST['message'] : '');
$who     = isset($_POST['instructor']) ? (string) $_POST['instructor'] : 'ian';

if ($name === '' || $message === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    bounce_back('?error=1');
}
if (!isset($RECIPIENTS[$who])) {
    $who = 'ian';
}

// ----------------------------------------------------------------- send
$instructor = $LABELS[$who];
$subject    = 'Website enquiry: ' . $name . ' to ' . $instructor;

$body = "New message from the Peebles Driving School website\n\n"
      . "Send to:   " . $instructor . "\n"
      . "Name:      " . $name . "\n"
      . "Email:     " . $email . "\n"
      . "Phone:     " . ($phone !== '' ? $phone : '(not given)') . "\n\n"
      . $message . "\n";

$headers = "From: Peebles Driving School website <no-reply@peeblesdrivingschool.com>\r\n"
         . "Reply-To: " . $name . " <" . $email . ">\r\n"
         . "Content-Type: text/plain; charset=UTF-8";

$sent = @mail($RECIPIENTS[$who], $subject, $body, $headers);

bounce_back($sent ? '?sent=1' : '?error=1');
