# MKT_B_asset_not_restored: the restore drops the asset files the backup carried.
BEGIN {
    $from = q~        $this->add_related_files('mod_flexbook', 'asset', 'annotationitems');
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
