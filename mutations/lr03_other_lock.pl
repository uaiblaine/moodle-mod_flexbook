# LR03_other_lock: a flexbook's results are written under the lock of the interactive video with its number.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from0 = q~shared_results::serialise('flexbook',~;
    $to0 = q~shared_results::serialise('interactivevideo',~;
}
s/\Q$from0\E/$to0/;
