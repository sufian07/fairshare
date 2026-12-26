<?php

// What is not here comes from Livewire's defaults.
return [
    'component_layout' => 'components.page',
    'csp_safe' => true, // no eval, so the page can forbid it
    'navigate' => ['show_progress_bar' => false, 'progress_bar_color' => '#000'],
];
