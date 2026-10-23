# MKT_A_asset_not_backed_up: the backup leaves an interaction's asset files out again.
BEGIN {
    $from = q~        $item->annotate_files('mod_flexbook', 'asset', 'id');
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
