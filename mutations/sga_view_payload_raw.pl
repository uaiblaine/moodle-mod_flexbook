# SGA_view_payload_raw: view.php sends the raw rows in the player's annotations block.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$items = mod_flexbook\util::get_items_for_viewer($cm->id, $modulecontext);~;
    $to = q~$items = mod_flexbook\util::get_items($cm->id, $modulecontext->id);~;
}
s/\Q$from\E/$to/;
