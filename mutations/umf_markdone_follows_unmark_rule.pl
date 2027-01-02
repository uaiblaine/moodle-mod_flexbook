# UMF_markdone_follows_unmark_rule: A mark-done of a completed interaction, a resubmission, is judged as an un-mark.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if (!$markdone) {
            self::require_unmark_allowed(~;
    $to = q~        if (true) {
            self::require_unmark_allowed(~;
}
s/\Q$from\E/$to/;
