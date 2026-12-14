# LOWB_clear_accepts_foreign_item: a staff clear accepts an existing interaction of another activity.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            if ((int) $item->annotationid !== (int) $cm->instance) {
                throw~;
    $to = q~            if (false) {
                throw~;
}
s/\Q$from\E/$to/;
