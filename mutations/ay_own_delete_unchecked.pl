# AY_own_delete_unchecked: A learner clears an interaction the activity does not offer to clear.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            util::require_own_item_deletion_allowed($cm, (int) $itemid, (int) $record->userid);~;
    $to = q~            $itemid = (int) $itemid;~;
}
s/\Q$from\E/$to/;
