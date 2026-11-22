# CUJ_merge_zeroes_without_clear: The merge takes the completion instant away without a clear having won.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            if ($removedbyclear && !util::meets_completion_rule(~;
    $to = q~            if (!util::meets_completion_rule(~;
}
s/\Q$from\E/$to/;
