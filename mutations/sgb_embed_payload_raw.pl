# SGB_embed_payload_raw: embed.php sends the raw row.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$annotation = (array) mod_flexbook\util::project_item_for_viewer(
    mod_flexbook\util::get_item($id, $modulecontext->id),
    $modulecontext
);~;
    $to = q~$annotation = (array) mod_flexbook\util::get_item($id, $modulecontext->id);~;
}
s/\Q$from\E/$to/;
