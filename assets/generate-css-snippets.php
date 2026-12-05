<?php

$margin_padding = [
    'm' => 'margin',
    'mx' => 'margin-inline',
    'my' => 'margin-block',
    'mt' => 'margin-top',
    'mb' => 'margin-bottom',

    'p' => 'padding',
    'px' => 'padding-inline',
    'py' => 'padding-block',
    'pt' => 'padding-top',
    'pb' => 'padding-bottom',
];

echo "/**\n * Margin & Padding\n */\n\n";

foreach ($margin_padding as $short => $long) {
    foreach ([0, 1, 2, 4] as $i) {
        $class = $i === 1 ? $short : "$short-$i";

        echo ".$class { $long: {$i}rem; }\n";
    }
}

echo "\n\n/**\n * Row & Column\n */\n\n";

foreach (['row', 'column'] as $direction) {
    foreach ([0, 1, 2, 4] as $i) {
        $class = $i === 1 ? $direction : "$direction-$i";

        echo ".$class { display: flex; flex-direction: $direction; gap: {$i}rem; }\n";
    }
}

echo "\n\n/**\n * Justify & Align\n */\n\n";

$justify = [
    'start' => 'start',
    'end' => 'end',
    'between' => 'space-between',
    'around' => 'space-around',
];

foreach ($justify as $short => $long) {
    echo ".$short { justify-content: $long; }\n";
}

foreach (['start', 'center', 'end'] as $align) {
    echo ".items-$short { align-items: $align; }\n";
}

