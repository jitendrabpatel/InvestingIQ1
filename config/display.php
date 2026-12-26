<?php

/*
|--------------------------------------------------------------------------
| Display settings
|--------------------------------------------------------------------------
|
| What each user can change about how the app looks. The first option of each setting is the
| default. Every option becomes a data-* attribute on <html>, styled in resources/css/app.css.
|
*/

return [
    'presets' => [
        'day' => ['label' => 'Market light', 'theme' => 'light', 'font' => 'instrument', 'weight' => 'light', 'density' => 'comfortable'],
        'night' => ['label' => 'Market dark', 'theme' => 'dark', 'font' => 'instrument', 'weight' => 'light', 'density' => 'comfortable'],
        'reader' => ['label' => 'Easy reading', 'theme' => 'light', 'font' => 'readable', 'weight' => 'normal', 'density' => 'spacious'],
        'classic' => ['label' => 'Original', 'theme' => 'light', 'font' => 'classic', 'weight' => 'normal', 'density' => 'comfortable'],
    ],
    'settings' => [
        'theme' => [
            'label' => 'Colour theme',
            'help' => 'Light is easiest to read in daylight. Dark is easier on the eyes at night.',
            'options' => [
                'light' => ['Light', 'Bright background, dark text.'],
                'dark' => ['Dark', 'Dark background, light text.'],
                'system' => ['Match my device', 'Follows the light or dark setting of this phone or computer.'],
            ],
        ],
        'text_size' => [
            'label' => 'Text size',
            'help' => 'Everything scales together, including tables, so pages keep their layout.',
            'options' => [
                'auto' => ['Automatic', 'Slightly larger small print on phones and on very large monitors.'],
                'small' => ['Small', 'Fits more on screen. Good for laptops.'],
                'medium' => ['Standard', 'The original size.'],
                'large' => ['Large', 'Easier to read on tablets or from a distance.'],
                'xlarge' => ['Extra large', 'For reading without glasses or on a TV.'],
            ],
        ],
        'font' => [
            'label' => 'Font',
            'options' => [
                'default' => ['Adaptive', 'Lighter Instrument Sans on phones. Original InvestingIQ type on desktop.'],
                'instrument' => ['Instrument Sans', 'Open-source type with clear, compact figures. Served locally.'],
                'classic' => ['InvestingIQ original', 'Plus Jakarta Sans with Outfit headings.'],
                'system' => ['This device\'s font', 'San Francisco on Apple, Segoe on Windows, Roboto on Android. Loads fastest.'],
                'readable' => ['Extra readable', 'Atkinson Hyperlegible, designed to keep letters like I, l and 1 distinct.'],
                'serif' => ['Classic serif', 'A newspaper-style font for long reading.'],
            ],
        ],
        'weight' => [
            'label' => 'Text weight',
            'options' => [
                'normal' => ['Normal', 'Uses the default weight for your chosen font.'],
                'light' => ['Light', 'Regular text and medium labels with stronger stock names.'],
                'bold' => ['Bolder', 'Thicker letters. Helps on low-brightness or high-resolution screens.'],
            ],
        ],
        'contrast' => [
            'label' => 'Contrast',
            'options' => [
                'standard' => ['Standard', 'Soft grey labels and borders.'],
                'high' => ['High', 'Darker labels and stronger borders, for bright rooms or tired eyes.'],
            ],
        ],
        'density' => [
            'label' => 'Spacing',
            'options' => [
                'comfortable' => ['Comfortable', 'The original spacing.'],
                'compact' => ['Compact', 'Tighter table rows. More stocks on screen at once.'],
                'spacious' => ['Spacious', 'Taller rows and line spacing. Easier on touch screens.'],
            ],
        ],
        'phone_tables' => [
            'label' => 'Tables on phones',
            'help' => 'Only affects screens narrower than a tablet.',
            'options' => [
                'cards' => ['Cards', 'Expand a stock with + to see details. Swipe across monthly trends to compare periods.'],
                'scroll' => ['Scrolling table', 'Keep the full table and swipe sideways, like on a computer.'],
            ],
        ],
        'motion' => [
            'label' => 'Animations',
            'options' => [
                'full' => ['On', 'Smooth transitions and loading effects.'],
                'reduced' => ['Reduced', 'Turns off movement. Saves battery and helps with motion sensitivity.'],
            ],
        ],
    ],
];
