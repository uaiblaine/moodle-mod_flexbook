# UP21_owed_in_settings_lost: the learners on the settings' retry list are never graded.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $pairs[] = [$cmid, $userid];
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
