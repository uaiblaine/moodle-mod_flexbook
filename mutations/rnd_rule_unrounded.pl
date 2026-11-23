# RND_rule_unrounded: The completion percentage rule compares the unrounded quotient.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            $percentage = min(100, (int) round($usercompletioncount / $denominator * 100));~;
    $to = q~            $percentage = min(100, $usercompletioncount / $denominator * 100);~;
}
s/\Q$from\E/$to/;
