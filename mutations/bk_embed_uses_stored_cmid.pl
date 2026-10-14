# BK_embed_uses_stored_cmid: The standalone embed is authorised by the cmid stored on the row.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    [$cm] = \\mod_flexbook\\util::resolve_instance_context($item->annotationid);~;
    $to = q~    $cm = get_coursemodule_from_id('flexbook', $item->cmid, 0, false, MUST_EXIST);~;
}
s/\Q$from\E/$to/;
