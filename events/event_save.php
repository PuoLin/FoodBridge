<?php
// Helper functions for events pages

function event_csrf_token()
{
    if (empty($_SESSION['event_csrf_token'])) {
        $_SESSION['event_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['event_csrf_token'];
}

function check_event_csrf($redirectUrl)
{
    $posted = $_POST['csrf_token'] ?? '';
    $saved = $_SESSION['event_csrf_token'] ?? '';
    if (!is_string($posted) || $saved === '' || !hash_equals($saved, $posted)) {
        set_flash('danger', 'Form session expired. Please try again.');
        header('Location: ' . $redirectUrl);
        exit;
    }
}

function display_event_status($event)
{
    $status = $event['status'] ?? 'Open';
    $isPast = isset($event['is_past'])
        ? ((int) $event['is_past'] === 1)
        : (!empty($event['event_date']) && $event['event_date'] < date('Y-m-d'));

    if ($isPast && ($status === 'Open' || $status === 'Full')) {
        return 'Completed';
    }
    return $status;
}

function read_event_form()
{
    $fields = [
        'title',
        'description',
        'event_date',
        'start_time',
        'end_time',
        'location_name',
        'address',
        'city',
        'latitude',
        'longitude',
        'max_volunteers',
        'hub_id',
        'status',
    ];

    $event = [];
    foreach ($fields as $field) {
        $event[$field] = trim($_POST[$field] ?? '');
    }
    return $event;
}

function check_event_form($event, $conn, $ignoreId = 0)
{
    $errors = [];
    $allowedStatuses = ['Open', 'Full', 'Completed', 'Cancelled'];

    if (
        $event['title'] === '' ||
        $event['event_date'] === '' ||
        $event['start_time'] === '' ||
        $event['end_time'] === '' ||
        $event['location_name'] === '' ||
        $event['address'] === '' ||
        $event['city'] === '' ||
        $event['description'] === ''
    ) {
        $errors[] = 'Please fill in all required event fields.';
    }

    if (
        mb_strlen($event['title']) > 150 ||
        mb_strlen($event['location_name']) > 150 ||
        mb_strlen($event['address']) > 255 ||
        mb_strlen($event['city']) > 100
    ) {
        $errors[] = 'One or more text fields exceed the maximum allowed length.';
    }

    // Validate Date 
    if ($event['event_date'] !== '') {
        $dt = DateTime::createFromFormat('Y-m-d', $event['event_date']);
        if (!$dt || $dt->format('Y-m-d') !== $event['event_date']) {
            $errors[] = 'Please enter a valid event date.';
        } elseif ($ignoreId === 0 && $event['event_date'] < date('Y-m-d')) {
            $errors[] = 'Event date cannot be in the past.';
        }
    }

    // Validate time 
    if ($event['start_time'] !== '' && $event['end_time'] !== '') {
        if ($event['end_time'] <= $event['start_time']) {
            $errors[] = 'End time must be later than start time.';
        }
    }

    // Validate max_volunteers range
    if (!ctype_digit($event['max_volunteers']) || (int) $event['max_volunteers'] < 1 || (int) $event['max_volunteers'] > 500) {
        $errors[] = 'Max volunteers must be a whole number between 1 and 500.';
    }

    // Validate status
    if (!in_array($event['status'], $allowedStatuses, true)) {
        $errors[] = 'Please choose a valid event status.';
    }

    // Validate optional linked hub
    if ($event['hub_id'] !== '' && (!ctype_digit($event['hub_id']) || (int) $event['hub_id'] < 1)) {
        $errors[] = 'Invalid linked community hub selected.';
    }

    // Validate optional coordinates 
    $lat = $event['latitude'];
    $lng = $event['longitude'];
    if ($lat !== '' || $lng !== '') {
        if (!is_numeric($lat) || !is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            $errors[] = 'Please enter valid latitude and longitude values, or leave both blank.';
        }
    }

    // Check duplicate of Event
    if ($event['title'] !== '' && $event['event_date'] !== '' && count($errors) === 0) {
        $stmt = mysqli_prepare($conn, "SELECT event_id FROM events WHERE title = ? AND event_date = ? AND event_id <> ?");
        mysqli_stmt_bind_param($stmt, 'ssi', $event['title'], $event['event_date'], $ignoreId);
        mysqli_stmt_execute($stmt);
        $dup = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if ($dup) {
            $errors[] = 'An event with this exact title already exists on that date.';
        }
    }

    return $errors;
}
