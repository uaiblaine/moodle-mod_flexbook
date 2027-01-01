# UMA_unmark_unchecked: A learner's un-mark through the save withdraws any completion of theirs.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            self::require_unmark_allowed($cm, (int) $toggledid, (int) $userid);~;
    $to = q~            $toggledid = (string) $toggledid;~;
}
s/\Q$from\E/$to/;
