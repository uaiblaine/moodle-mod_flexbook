# L34_partial_score_reads_as_full: a partial score counts for all of a lowered worth.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~min($counted, $worth)~;
    $to = q~min($xp, $worth)~;
}
s/\Q$from\E/$to/;
