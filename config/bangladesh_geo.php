<?php

/*
|--------------------------------------------------------------------------
| Bangladesh Administrative Centroids (8 Divisions & 64 Districts)
|--------------------------------------------------------------------------
|
| Approximate regional administrative headquarters / centroid coordinates
| sourced from public OpenStreetMap / Bangladesh Gazetteer (BBS GeoCode)
| open administrative data (ODbL / Public Domain reference).
|
| Stored in [latitude, longitude] order. Never used as exact incident sites;
| heatmap visualization strictly aggregates approved public cases per region.
|
*/

return [
    'source' => 'Public Bangladesh Gazetteer / OpenStreetMap regional administrative centroids (ODbL)',

    'bounds' => [
        'min_lat' => 20.30,
        'max_lat' => 26.80,
        'min_lng' => 87.90,
        'max_lng' => 92.90,
    ],

    'division_aliases' => [
        'barisal' => 'Barishal',
        'chittagong' => 'Chattogram',
    ],

    'district_aliases' => [
        'barisal' => 'Barishal',
        'bogra' => 'Bogura',
        'chittagong' => 'Chattogram',
        'comilla' => 'Cumilla',
        'jessore' => 'Jashore',
        'jhalokathi' => 'Jhalokati',
        'nawabganj' => 'Chapainawabganj',
        'chapai nawabganj' => 'Chapainawabganj',
        'netrakona' => 'Netrokona',
        'brahman baria' => 'Brahmanbaria',
        'coxs bazar' => "Cox's Bazar",
    ],

    'divisions' => [
        'Barishal' => ['lat' => 22.7010, 'lng' => 90.3535],
        'Chattogram' => ['lat' => 22.3569, 'lng' => 91.7832],
        'Dhaka' => ['lat' => 23.8103, 'lng' => 90.4125],
        'Khulna' => ['lat' => 22.8456, 'lng' => 89.5403],
        'Mymensingh' => ['lat' => 24.7471, 'lng' => 90.4203],
        'Rajshahi' => ['lat' => 24.3745, 'lng' => 88.6042],
        'Rangpur' => ['lat' => 25.7439, 'lng' => 89.2752],
        'Sylhet' => ['lat' => 24.8949, 'lng' => 91.8687],
    ],

    'districts' => [
        // Barishal Division (6)
        'Barguna' => ['lat' => 22.1590, 'lng' => 90.1260],
        'Barishal' => ['lat' => 22.7010, 'lng' => 90.3535],
        'Bhola' => ['lat' => 22.6859, 'lng' => 90.6482],
        'Jhalokati' => ['lat' => 22.6406, 'lng' => 90.1987],
        'Patuakhali' => ['lat' => 22.3596, 'lng' => 90.3299],
        'Pirojpur' => ['lat' => 22.5841, 'lng' => 89.9720],

        // Chattogram Division (11)
        'Bandarban' => ['lat' => 22.1953, 'lng' => 92.2184],
        'Brahmanbaria' => ['lat' => 23.9571, 'lng' => 91.1119],
        'Chandpur' => ['lat' => 23.2333, 'lng' => 90.6713],
        'Chattogram' => ['lat' => 22.3569, 'lng' => 91.7832],
        "Cox's Bazar" => ['lat' => 21.4272, 'lng' => 92.0058],
        'Cumilla' => ['lat' => 23.4607, 'lng' => 91.1809],
        'Feni' => ['lat' => 23.0159, 'lng' => 91.3976],
        'Khagrachhari' => ['lat' => 23.1193, 'lng' => 91.9847],
        'Lakshmipur' => ['lat' => 22.9447, 'lng' => 90.8282],
        'Noakhali' => ['lat' => 22.8696, 'lng' => 91.0994],
        'Rangamati' => ['lat' => 22.6533, 'lng' => 92.1789],

        // Dhaka Division (13)
        'Dhaka' => ['lat' => 23.8103, 'lng' => 90.4125],
        'Faridpur' => ['lat' => 23.6071, 'lng' => 89.8429],
        'Gazipur' => ['lat' => 24.0023, 'lng' => 90.4264],
        'Gopalganj' => ['lat' => 23.0051, 'lng' => 89.8266],
        'Kishoreganj' => ['lat' => 24.4449, 'lng' => 90.7766],
        'Madaripur' => ['lat' => 23.1641, 'lng' => 90.1897],
        'Manikganj' => ['lat' => 23.8617, 'lng' => 90.0003],
        'Munshiganj' => ['lat' => 23.5422, 'lng' => 90.5305],
        'Narayanganj' => ['lat' => 23.6238, 'lng' => 90.5000],
        'Narsingdi' => ['lat' => 23.9322, 'lng' => 90.7154],
        'Rajbari' => ['lat' => 23.7574, 'lng' => 89.6445],
        'Shariatpur' => ['lat' => 23.2423, 'lng' => 90.4348],
        'Tangail' => ['lat' => 24.2513, 'lng' => 89.9167],

        // Khulna Division (10)
        'Bagerhat' => ['lat' => 22.6516, 'lng' => 89.7859],
        'Chuadanga' => ['lat' => 23.6402, 'lng' => 88.8418],
        'Jashore' => ['lat' => 23.1664, 'lng' => 89.2081],
        'Jhenaidah' => ['lat' => 23.5448, 'lng' => 89.1539],
        'Khulna' => ['lat' => 22.8456, 'lng' => 89.5403],
        'Kushtia' => ['lat' => 23.9013, 'lng' => 89.1205],
        'Magura' => ['lat' => 23.4873, 'lng' => 89.4199],
        'Meherpur' => ['lat' => 23.7622, 'lng' => 88.6318],
        'Narail' => ['lat' => 23.1725, 'lng' => 89.5127],
        'Satkhira' => ['lat' => 22.7185, 'lng' => 89.0705],

        // Mymensingh Division (4)
        'Jamalpur' => ['lat' => 24.9375, 'lng' => 89.9378],
        'Mymensingh' => ['lat' => 24.7471, 'lng' => 90.4203],
        'Netrokona' => ['lat' => 24.8803, 'lng' => 90.7279],
        'Sherpur' => ['lat' => 25.0205, 'lng' => 90.0153],

        // Rajshahi Division (8)
        'Bogura' => ['lat' => 24.8465, 'lng' => 89.3776],
        'Chapainawabganj' => ['lat' => 24.5965, 'lng' => 88.2775],
        'Joypurhat' => ['lat' => 25.0968, 'lng' => 89.0227],
        'Naogaon' => ['lat' => 24.7936, 'lng' => 88.9318],
        'Natore' => ['lat' => 24.4206, 'lng' => 89.0003],
        'Pabna' => ['lat' => 24.0064, 'lng' => 89.2372],
        'Rajshahi' => ['lat' => 24.3745, 'lng' => 88.6042],
        'Sirajganj' => ['lat' => 24.4534, 'lng' => 89.7007],

        // Rangpur Division (8)
        'Dinajpur' => ['lat' => 25.6217, 'lng' => 88.6354],
        'Gaibandha' => ['lat' => 25.3288, 'lng' => 89.5281],
        'Kurigram' => ['lat' => 25.8054, 'lng' => 89.6362],
        'Lalmonirhat' => ['lat' => 25.9923, 'lng' => 89.2847],
        'Nilphamari' => ['lat' => 25.9318, 'lng' => 88.8560],
        'Panchagarh' => ['lat' => 26.3411, 'lng' => 88.5542],
        'Rangpur' => ['lat' => 25.7439, 'lng' => 89.2752],
        'Thakurgaon' => ['lat' => 26.0337, 'lng' => 88.4617],

        // Sylhet Division (4)
        'Habiganj' => ['lat' => 24.3749, 'lng' => 91.4155],
        'Moulvibazar' => ['lat' => 24.4829, 'lng' => 91.7774],
        'Sunamganj' => ['lat' => 25.0658, 'lng' => 91.3950],
        'Sylhet' => ['lat' => 24.8949, 'lng' => 91.8687],
    ],
];
