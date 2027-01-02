# AJ_preview_for_anyone: Anyone asking for preview gets it.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        return \mod_flexbook\local\coursestaff::is_staff($context, $editororreporter)~;
    $to = q~        return true~;
}
s/\Q$from\E/$to/;
