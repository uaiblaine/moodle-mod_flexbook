# W205_deletion_group_ignores_state: the option of before completion decides after it too.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$group = $displayoptions[$completed ? 'aftercompletionbehavior' : 'beforecompletionbehavior'] ?? null;~;
    $to = q~$group = $displayoptions['beforecompletionbehavior'] ?? null;~;
}
s/\Q$from\E/$to/;
