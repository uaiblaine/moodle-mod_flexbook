# UMB_unlisted_unmark_refused: An un-mark of an interaction no row lists as completed is refused like a withdrawal.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if (!self::lists_completed_item($completedlists, $itemid)) {
            return;
        }
        if ($tracking === 'manual') {~;
    $to = q~        if (false) {
            return;
        }
        if ($tracking === 'manual') {~;
}
s/\Q$from\E/$to/;
