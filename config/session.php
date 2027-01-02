<?php

// Nothing uses sessions, but Laravel opens the session driver for every response it builds, and its
// default driver is the database. Keep this in memory, or every page depends on a `sessions` table.
return [
    'driver' => 'array',
];
