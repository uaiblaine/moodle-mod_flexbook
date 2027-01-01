# SGN_graded_completes_at_once: Without a threshold, one graded interaction completes the activity.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        return !empty($completioninputs['reachable'])
            && !array_diff($completioninputs['reachable'], array_map('strval', $completeditems));~;
    $to = q~        return true;~;
}
s/\Q$from\E/$to/;
