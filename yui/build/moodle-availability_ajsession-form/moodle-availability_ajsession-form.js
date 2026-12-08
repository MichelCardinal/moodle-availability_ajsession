YUI.add('moodle-availability_ajsession-form', function (Y, NAME) {

/* global M */

/**
 * Form editor for an Attendance Journeys session restriction.
 *
 * @module moodle-availability_ajsession-form
 */

M.availability_ajsession = M.availability_ajsession || {};
M.availability_ajsession.form = Y.Object(M.core_availability.plugin);

M.availability_ajsession.form.initInner = function(choices) {
    this.choices = choices;
};

M.availability_ajsession.form.getNode = function(json) {
    var component = 'availability_ajsession';
    var node = Y.Node.create('<label><span class="accesshide"></span> <select class="custom-select"></select></label>');
    node.one('span').set('text', M.util.get_string('labelsession', component));
    var select = node.one('select');
    var addOption = function(value, label) {
        var option = Y.Node.create('<option></option>');
        option.set('value', value);
        option.set('text', label);
        select.append(option);
    };
    addOption('', M.util.get_string('choosedots', 'moodle'));
    this.choices.forEach(function(choice) {
        addOption(choice.cm + ':' + choice.session, choice.label);
    });
    if (Number.isInteger(json.cm) && Number.isInteger(json.session)) {
        var key = json.cm + ':' + json.session;
        if (!this.choices.some(function(choice) {
            return choice.cm === json.cm && choice.session === json.session;
        })) {
            addOption(key, M.util.get_string('sessionunavailable', component));
        }
        select.set('value', key);
    }
    select.on('change', function() {
        M.core_availability.form.update();
    });
    return node;
};

M.availability_ajsession.form.fillValue = function(value, node) {
    var ids = node.one('select').get('value').split(':');
    value.cm = Number(ids[0]) || 0;
    value.session = Number(ids[1]) || 0;
};

M.availability_ajsession.form.fillErrors = function(errors, node) {
    if (!node.one('select').get('value')) {
        errors.push('availability_ajsession:errorselectsession');
    }
};


}, '@VERSION@', {"requires": ["base", "node", "event", "moodle-core_availability-form"]});
