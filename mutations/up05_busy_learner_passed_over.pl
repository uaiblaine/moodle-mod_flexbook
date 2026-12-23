# UP05_busy_learner_passed_over: a learner whose lock is busy is left with two rows and the step goes on.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            if (!$merged) {~;
    $to = q~            if (false) {~;
}
s/\Q$from\E/$to/;
