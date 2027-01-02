# SGQ_own_clear_unchecked: delete_own_completion_data clears any interaction, server-graded ones included.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $item = util::require_own_clearable_item((int) $itemid, (int) $cm->instance);
~;
    $to = q~        [$item] = util::resolve_item_context((int) $itemid);
~;
}
s/\Q$from\E/$to/;
