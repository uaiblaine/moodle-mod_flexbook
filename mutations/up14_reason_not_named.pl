# UP14_reason_not_named: the upgrade stops at a learner without saying why.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~'reason' => $reason];~;
    $to = q~'reason' => ''];~;
}
s/\Q$from\E/$to/;
