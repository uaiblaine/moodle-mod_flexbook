# PKB_pack_reads_the_shared_area: An import reads and clears an area every import of the activity shares.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $unpackedid = file_get_unused_draft_itemid();
        try {
            $file->extract_to_storage($packer, $usercontextid~;
    $to = q~        $unpackedid = file_get_unused_draft_itemid();
        $fs->delete_area_files($contextid, 'mod_flexbook', 'unpacked', $module);
        try {
            $file->extract_to_storage($packer, $usercontextid~;
}
s/\Q$from\E/$to/;
