# UMC_manual_unmark_refused: The un-mark of a manual interaction, the learner's hand toggle, follows the clear's rule.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        if ($tracking === 'manual') {~;
    $to = q~        if (false) {~;
}
s/\Q$from\E/$to/;
