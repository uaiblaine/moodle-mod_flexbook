# SGN_graded_completes_at_once: Without a threshold, one graded interaction completes the activity.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                $completed = !empty($completioninputs['reachable'])
                    && !array_diff($completioninputs['reachable'], array_map('strval', $storeditems));~;
    $to = q~                $completed = true;~;
}
s/\Q$from\E/$to/;
