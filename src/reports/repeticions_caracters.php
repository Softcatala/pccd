<?php

/**
 * This file is part of PCCD.
 *
 * (c) Pere Orga Esteve <pere@orga.cat>
 * (c) Víctor Pàmies i Riudor <vpamies@gmail.com>
 *
 * This source file is subject to the AGPL license that is bundled with this
 * source code in the file LICENSE.
 */

function string_has_consecutive_repeated_chars(string $str): bool
{
    $commonly_doubled_chars = ['c', 'd', 'e', 'l', 'm', 'n', 'o', 'r', 's', 'u'];
    $previous = '';
    $count = 0;
    foreach (mb_str_split($str) as $char) {
        if ($char !== $previous) {
            $previous = $char;
            $count = 1;

            continue;
        }

        $count++;
        if ($count > 2 || !in_array($char, $commonly_doubled_chars, true)) {
            return true;
        }
    }

    return false;
}

function test_repeticio_caracters(): void
{
    require_once __DIR__ . '/../common.php';

    echo '<h3>Paremiotipus amb una repetició de caràcters inusual</h3>';
    $paremiotipus = db_query('SELECT `Display` FROM `paremiotipus_display`')->fetchAll(PDO::FETCH_COLUMN);
    $output = '';
    foreach ($paremiotipus as $p) {
        if (string_has_consecutive_repeated_chars($p)) {
            $output .= $p . "\n";
        }
    }
    if ($output === '') {
        echo '<pre class="empty">(cap resultat)</pre>';
    } else {
        echo "<details><pre>{$output}</pre></details>";
    }

    echo '<h3>Modismes amb una repetició de caràcters inusual</h3>';
    $modismes = db_query('SELECT DISTINCT `MODISME` FROM `00_PAREMIOTIPUS`')->fetchAll(PDO::FETCH_COLUMN);
    $output = '';
    foreach ($modismes as $m) {
        if (string_has_consecutive_repeated_chars($m)) {
            $output .= $m . "\n";
        }
    }
    if ($output === '') {
        echo '<pre class="empty">(cap resultat)</pre>';
    } else {
        echo "<details><pre>{$output}</pre></details>";
    }
}
