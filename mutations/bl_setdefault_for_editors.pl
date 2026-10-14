# BL_setdefault_for_editors: The set-as-default button is offered without course manage.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~    "cansetdefaults" => has_capability('mod/flexbook:manage', $coursecontext),~;
    $to = q~    "cansetdefaults" => true,~;
}
s/\Q$from\E/$to/;
