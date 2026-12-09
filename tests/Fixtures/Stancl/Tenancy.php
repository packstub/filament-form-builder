<?php

namespace Stancl\Tenancy;

// The two properties of stancl/tenancy's Tenancy that Uploads reads; the
// package is not a dev dependency.
if (! class_exists(Tenancy::class)) {
    class Tenancy
    {
        public bool $initialized = false;

        public ?object $tenant = null;
    }
}
