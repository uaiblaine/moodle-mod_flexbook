# SGJ_missing_xp_credited: A grader that sends no XP is credited the configured worth.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $originalxp = isset($detail->xp) ? (float) $detail->xp : 0.0;~;
    $to = q~        $originalxp = isset($detail->xp) ? (float) $detail->xp : $max;~;
}
s/\Q$from\E/$to/;
