// Grade order is a display position and can differ from the academic grade number.
export const gradeIs12 = grade => Boolean(grade) && [grade.grade,grade.grade_short_name]
    .some(value => /(^|[^0-9])12([^0-9]|$)/.test(String(value ?? '')));
