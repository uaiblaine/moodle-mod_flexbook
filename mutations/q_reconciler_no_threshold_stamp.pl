# Q_reconciler_no_threshold_stamp: A union that reaches the threshold gets no completion instant.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~if ($timecompleted === 0 && $inputs['threshold'] > 0 &&~;
    $to = q~if (false && $inputs['threshold'] > 0 &&~;
}
s/\Q$from\E/$to/;
