# W221_override_undercounts: an override drops the XP of a detail that carries none.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~$earned = self::sum_completed_xp($decodeddetails, $completeditems, $itemmaxmap);~;
    $to = q~$earned = \mod_interactivevideo\report_helper::sum_earned_xp($decodeddetails, $completeditems);~;
}
s/\Q$from\E/$to/;
