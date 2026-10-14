# EI_walk_gets_its_own_budget: The walk starts a fresh time limit after the retries.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            'deadline' => $deadline,
~;
    $to = q~            'timelimit' => $timelimit,
~;
}
s/\Q$from\E/$to/;
