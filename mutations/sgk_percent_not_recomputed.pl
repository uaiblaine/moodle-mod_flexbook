# SGK_percent_not_recomputed: A clamped completion keeps the percent the client claimed.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $detail->percent = min($max > 0 ? ($detail->xp / $max) : 0, $share ?? INF);
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
