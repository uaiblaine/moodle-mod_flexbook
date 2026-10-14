# CL_since_ignored: Every run walks the whole table whatever the period.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~'incremental' => $since > 0,~;
    $to = q~'incremental' => false,~;
}
s/\Q$from\E/$to/;
