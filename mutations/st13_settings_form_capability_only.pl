# ST13_settings_form_capability_only: The course settings form asks :manage alone.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        \mod_flexbook\local\coursestaff::require_staff($this->get_context_for_dynamic_submission(), 'mod/flexbook:manage');~;
    $to = q~        require_capability('mod/flexbook:manage', $this->get_context_for_dynamic_submission());~;
}
s/\Q$from\E/$to/;
