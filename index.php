<?php
define('MARKUP_RATE', 1.15);
define('DECIMAL_PRECISION', 2);
define('API_TIMEOUT', 30);

$arrivalDate = '2026-01-05';
$departureDate = '2026-01-06';
$roomQty = 1;
$guestQty = 1;
$location = '25.0657,25.3586,55.1035,55.5650'; // Dubai latitude longitude

list($checkIn, $checkOut) = validateDates($arrivalDate, $departureDate);

$nights = max(1, $checkIn->diff($checkOut)->days);

$baseUrl = 'https://apidojo-booking-v1.p.rapidapi.com/properties/list-by-map';
$apiKey = '2f99710b2bmsh5ee0b93763576e0p1cdd18jsn103acf6b43ad';

$fields = http_build_query([
    'arrival_date' => $arrivalDate,
    'departure_date' => $departureDate,
    'room_qty' => $roomQty,
    'guest_qty' => $guestQty,
    'bbox' => $location,
]);
$url = $baseUrl . '?' . $fields;
//open connection
try {
    $data = fetchHotels($url, $apiKey);
    $formatedHotels = mapHotels($data, $nights);
    header('Content-Type: application/json');
    echo json_encode($formatedHotels, JSON_PRETTY_PRINT);
//    echo "Total count: ". count($formatedHotels);
//    echo "Number of nights: {$nights}";
} catch (Throwable $throwable) {
    echo json_encode(['error' => $throwable->getMessage()]);
    exit();
}


//echo '<pre>';
//print_r($data['result'][0]);
//echo '</pre>';

/**
 * @param string $checkInDate
 * @param string $checkOutDate
 * @return DateTime[]
 */
function validateDates(string $checkInDate, string $checkOutDate) {
    $today = new DateTime('today');

    $checkIn = DateTime::createFromFormat('Y-m-d', $checkInDate);
    $checkOut = DateTime::createFromFormat('Y-m-d', $checkOutDate);

    if(!$checkIn || !$checkOut){
        throw new RuntimeException('Check-in or check-out date are not valid');
    }

    if($checkOut <= $checkIn){
        throw new RuntimeException('Check-out date must be greater than check-in date.');
    }

    if ($checkIn < $today){
        throw new RuntimeException('Check-in date cannot be in the past.');
    }

    return [$checkIn, $checkOut];
}

/**
 * @param string $url
 * @param $apiKey
 * @return mixed
 */
function fetchHotels(string $url, $apiKey ) {
    $ch = curl_init();

    //set options
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'x-rapidapi-key: ' . $apiKey,
        'x-rapidapi-host: apidojo-booking-v1.p.rapidapi.com',
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, API_TIMEOUT);

    //execute post
    $result = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if($result === false){
        $err = curl_error($ch);
        throw new RuntimeException($err);
    }
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($httpCode !== 200) {
        throw new RuntimeException("API failed with HTTP {$httpCode}: {$result}");
    }
    curl_close($ch);

    return json_decode($result, true);
}

/**
 * @param $data
 * @param $nights
 * @return array
 */
function mapHotels($data, $nights): array {
    $hotelData = [];
    if(empty($data['result'])){
        throw new RuntimeException("API hotel data is empty");
    }
    foreach ($data['result'] as $hotel){
        $totalPrice = (float) ($hotel['min_total_price'] ?? 0);
        $pricePerNight = $totalPrice / $nights;
        $hotelData[] = (object)[
            "hotel_id" => $hotel['hotel_id'],
            "img" => $hotel['main_photo_url'] ?? '',
            "name" => $hotel['hotel_name'],
            "location" => $hotel['city'] . ' ' . $hotel['country_trans'],
            "address" => $hotel['address'],
            "stars" => $hotel['stars'] ?? 'N/A',
            "rating" => $hotel['rating'] ?? 'N/A',
            "latitude" => $hotel['latitude'],
            "longitude" => $hotel['longitude'],
            "actual_price" => round($totalPrice,DECIMAL_PRECISION),
            "actual_price_per_night" => round($pricePerNight,DECIMAL_PRECISION),
            "markup_price" => round($totalPrice * MARKUP_RATE,DECIMAL_PRECISION), // 15% markup
            "markup_price_per_night" => round($pricePerNight * MARKUP_RATE,DECIMAL_PRECISION),
            "currency" => $hotel['price_breakdown']['currency'] ?? 'N/A',
            "booking_currency" => $hotel['price_breakdown']['currency'] ?? 'N/A',
            "service_fee" => $hotel['service_fee'] ?? 0,
            "supplier_name" => $hotel['supplier_name'] ?? '',
            "supplier_id" => $hotel['supplier_id'] ?? '',
            "redirect" => $hotel['url'],
            "booking_data" => (object)[],
            "color" => $hotel['color'] ?? 'N/A',
        ];
    }
    return $hotelData;
}
