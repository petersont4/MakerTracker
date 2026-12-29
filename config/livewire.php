<?php

// Only what is different from vendor/livewire/livewire/config/livewire.php.
return [

    'temporary_file_upload' => [
        // In kilobytes: 64 MB, for datasheets. The Dockerfile has the limit of PHP itself.
        'rules' => ['required', 'file', 'max:65536'],
    ],

];
