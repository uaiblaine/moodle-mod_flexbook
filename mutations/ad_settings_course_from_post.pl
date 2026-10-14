# AD_settings_course_from_post: The course settings land on the posted courseid.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $data->courseid = $this->get_courseid();
        $data->contextid~;
    $to = q~        $data->courseid = (int) $this->optional_param('courseid', 0, PARAM_INT);
        $data->contextid~;
}
s/\Q$from\E/$to/;
