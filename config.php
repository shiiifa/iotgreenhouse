<?php



// Settings for the dashboard. Keep this file private (never upload it to GitHub).
// No 'site' filter: every reading in the bucket is shown, whatever its tags.
return [
    'url'         => 'http://10.114.38.62:8086',   // e.g. http://192.168.1.50:8086
    'token'       => '4wEBs2bHOyvAaXfPBEZ7xu8awWHtbeX34Fhf6_pOoNyFtnkiz9DGrh08sxKSEPqR0uBStPXSy5IiIvk4hC5c5w==',    // token with READ access to the bucket
    'org'         => 'greenhouse2026',               // exact local org name
    'bucket'      => 'greenhousebucket',
    'stats_range' => '-30d',                        // period used for min/max/avg/count
    'stale_after' => 60,                            // seconds without data before a sensor shows "Stale"
];
