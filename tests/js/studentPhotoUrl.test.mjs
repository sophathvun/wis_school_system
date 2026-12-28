import test from 'node:test';
import assert from 'node:assert/strict';
import {studentPhotoUrl} from '../../resources/js/helpers/studentPhotoUrl.js';

test('prefers server-supplied signed URLs while preserving legacy local sources', () => {
    assert.equal(studentPhotoUrl({photo_path:'student_photos/old.webp',photo_url:'https://school.test/student-photos/1/image?signature=abc'}), 'https://school.test/student-photos/1/image?signature=abc');
    assert.equal(studentPhotoUrl({photo_path:'student_photos/name with spaces.webp'}), '/storage/student_photos/name%20with%20spaces.webp');
    assert.equal(studentPhotoUrl({photo_path:'/student_photos/a.webp'}), '/storage/student_photos/a.webp');
    assert.equal(studentPhotoUrl({photo_url:'/student-photos/1/image?signature=abc'}), '/student-photos/1/image?signature=abc');
    assert.equal(studentPhotoUrl({photo_url:'javascript:alert(1)',photo_path:'student_photos/a.webp'}), '/storage/student_photos/a.webp');
    assert.equal(studentPhotoUrl({photo_url:'//external.test/photo'}), '');
    assert.equal(studentPhotoUrl(null), '');
});
