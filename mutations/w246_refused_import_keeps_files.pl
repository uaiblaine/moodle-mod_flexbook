# W246_refused_import_keeps_files: a failed import keeps the files of its pages.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~get_file_storage()->delete_area_files($contextid, 'mod_flexbook', $filearea, $newid);~;
    $to = q~clearstatcache();~;
}
s/\Q$from\E/$to/;
