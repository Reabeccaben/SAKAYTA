<?php

require_once __DIR__ . '/../includes/api_auth.php';


// ==========================================
// RESPONSE HEADERS
// ==========================================

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');


// ==========================================
// ALLOW GET REQUEST ONLY
// ==========================================

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

    header('Allow: GET');

    apiAuthResponse(
        405,
        'Method not allowed.'
    );

}


// ==========================================
// REQUIRE VALID API KEY
// ==========================================

$apiAccount = requireApiKey(['admin']);


// ==========================================
// GET AVAILABLE TRIPS
// ==========================================

try {

    $pdo = db();


    // OPTIONAL SEARCH FILTERS

    $originId = filter_input(
        INPUT_GET,
        'origin_id',
        FILTER_VALIDATE_INT
    );

    $destinationId = filter_input(
        INPUT_GET,
        'destination_id',
        FILTER_VALIDATE_INT
    );

    $travelDate = $_GET['travel_date'] ?? '';

    $vehicleType = $_GET['vehicle_type'] ?? '';



    // ==========================================
    // VALIDATE SEARCH FILTERS
    // ==========================================

    if (
        isset($_GET['origin_id']) &&
        (!$originId || $originId < 1)
    ) {

        apiAuthResponse(
            400,
            'Invalid origin ID.'
        );

    }

    if (
        isset($_GET['destination_id']) &&
        (!$destinationId || $destinationId < 1)
    ) {

        apiAuthResponse(
            400,
            'Invalid destination ID.'
        );

    }

    if (
        $originId &&
        $destinationId &&
        $originId === $destinationId
    ) {

        apiAuthResponse(
            400,
            'Origin and destination must be different.'
        );

    }

    if (!is_string($travelDate)) {

        apiAuthResponse(
            400,
            'Invalid travel date.'
        );

    }

    if ($travelDate !== '') {

        if (!preg_match(
            '/^\d{4}-\d{2}-\d{2}$/D',
            $travelDate
        )) {

            apiAuthResponse(
                400,
                'Invalid travel date format.'
            );

        }

        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $travelDate
        );

        if (
            !$date ||
            $date->format('Y-m-d') !== $travelDate
        ) {

            apiAuthResponse(
                400,
                'Invalid travel date.'
            );

        }

    }

    if (!is_string($vehicleType)) {

        apiAuthResponse(
            400,
            'Invalid vehicle type.'
        );

    }

    $vehicleType = strtolower(trim($vehicleType));

    if (!in_array(
        $vehicleType,
        ['', 'all', 'bus', 'van'],
        true
    )) {

        apiAuthResponse(
            400,
            'Vehicle type must be bus, van or all.'
        );

    }



    // ==========================================
    // BASE SQL QUERY
    // ==========================================

    $sql = "
        SELECT
            t.trip_id,

            r.route_id,
            r.route_name,

            origin.destination_id AS origin_id,
            origin.destination_name AS origin,

            destination.destination_id AS destination_id,
            destination.destination_name AS destination,

            vt.type_name AS vehicle_type,
            v.vehicle_name,

            t.departure_date,
            t.departure_time,
            t.estimated_arrival,

            r.distance_km,
            r.estimated_duration_minutes,

            t.fare,
            t.total_seats,

            tsa.available_seats,

            t.trip_status

        FROM trips t

        INNER JOIN routes r
            ON t.route_id = r.route_id

        INNER JOIN destinations origin
            ON r.origin_id = origin.destination_id

        INNER JOIN destinations destination
            ON r.destination_id = destination.destination_id

        INNER JOIN vehicles v
            ON t.vehicle_id = v.vehicle_id

        INNER JOIN vehicle_types vt
            ON v.type_id = vt.type_id

        INNER JOIN drivers d
            ON t.driver_id = d.driver_id

        INNER JOIN users u
            ON d.user_id = u.user_id

        INNER JOIN trip_seat_availability tsa
            ON t.trip_id = tsa.trip_id

        WHERE t.trip_status IN (
            'scheduled',
            'boarding'
        )

        AND TIMESTAMP(
            t.departure_date,
            t.departure_time
        ) >= NOW()

        AND r.route_status = 'active'

        AND origin.is_active = 1

        AND destination.is_active = 1

        AND v.vehicle_status = 'available'

        AND d.availability_status = 'available'

        AND d.license_expiry >= CURDATE()

        AND u.account_status = 'active'

        AND u.role = 'driver'

        AND tsa.available_seats > 0

        AND EXISTS (

            SELECT 1

            FROM driver_vehicle_verifications dv

            WHERE dv.driver_id = t.driver_id

              AND dv.vehicle_id = t.vehicle_id

              AND dv.verification_status = 'approved'

        )
    ";

    $params = [];



    // ==========================================
    // APPLY ORIGIN FILTER
    // ==========================================

    if ($originId) {

        $sql .= "
            AND r.origin_id = ?
        ";

        $params[] = $originId;

    }



    // ==========================================
    // APPLY DESTINATION FILTER
    // ==========================================

    if ($destinationId) {

        $sql .= "
            AND r.destination_id = ?
        ";

        $params[] = $destinationId;

    }



    // ==========================================
    // APPLY TRAVEL DATE FILTER
    // ==========================================

    if ($travelDate !== '') {

        $sql .= "
            AND t.departure_date = ?
        ";

        $params[] = $travelDate;

    }



    // ==========================================
    // APPLY VEHICLE TYPE FILTER
    // ==========================================

    if (
        $vehicleType !== '' &&
        $vehicleType !== 'all'
    ) {

        $sql .= "
            AND LOWER(vt.type_name) = ?
        ";

        $params[] = $vehicleType;

    }



    // ==========================================
    // SORT AND LIMIT RESULTS
    // ==========================================

    $sql .= "
        ORDER BY
            t.departure_date ASC,
            t.departure_time ASC,
            t.trip_id ASC

        LIMIT 100
    ";



    // ==========================================
    // EXECUTE QUERY
    // ==========================================

    $stmt = $pdo->prepare($sql);

    $stmt->execute($params);

    $trips = $stmt->fetchAll();



    // ==========================================
    // FORMAT API RESULTS
    // ==========================================

    $results = [];

    foreach ($trips as $trip) {

        $results[] = [

            'trip_id' =>
                (int) $trip['trip_id'],

            'route_id' =>
                (int) $trip['route_id'],

            'route_name' =>
                $trip['route_name'],

            'origin_id' =>
                (int) $trip['origin_id'],

            'origin' =>
                $trip['origin'],

            'destination_id' =>
                (int) $trip['destination_id'],

            'destination' =>
                $trip['destination'],

            'vehicle_type' =>
                $trip['vehicle_type'],

            'vehicle_name' =>
                $trip['vehicle_name'],

            'departure_date' =>
                $trip['departure_date'],

            'departure_time' =>
                $trip['departure_time'],

            'estimated_arrival' =>
                $trip['estimated_arrival'],

            'distance_km' =>
                (float) $trip['distance_km'],

            'estimated_duration_minutes' =>
                (int) $trip['estimated_duration_minutes'],

            'fare' =>
                (float) $trip['fare'],

            'currency' =>
                'PHP',

            'total_seats' =>
                (int) $trip['total_seats'],

            'available_seats' =>
                (int) $trip['available_seats'],

            'trip_status' =>
                $trip['trip_status']

        ];

    }



    // ==========================================
    // RETURN SUCCESSFUL JSON RESPONSE
    // ==========================================

    http_response_code(200);

    echo json_encode([

        'success' => true,

        'message' =>
            'Available trips retrieved successfully.',

        'count' =>
            count($results),

        'limit' =>
            100,

        'data' =>
            $results

    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

    exit;


} catch (Throwable $e) {

    error_log(
        'Available Trips API Error: ' .
        $e->getMessage()
    );

    apiAuthResponse(
        500,
        'Unable to retrieve available trips.'
    );

}