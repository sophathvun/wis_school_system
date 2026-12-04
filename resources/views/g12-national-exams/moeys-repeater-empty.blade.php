<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>G12 National Exam Repeater List</title>
<style>body{margin:0;background:#eef2f7;font:16px/1.6 Arial,sans-serif;color:#233753}.notice{box-sizing:border-box;max-width:720px;margin:60px auto;background:#fff;border:1px solid #dce4f0;border-radius:16px;padding:28px;box-shadow:0 8px 28px #23375312}h1{font-size:23px;margin:0 0 14px}p{margin:12px 0}.actions{display:flex;gap:12px;flex-wrap:wrap;margin-top:24px}.actions a,.actions button{font:inherit;text-decoration:none;background:#3b70c6;color:white;border:0;border-radius:8px;padding:10px 18px;cursor:pointer}.actions button{background:#233753}@media(max-width:760px){.notice{margin:24px 12px;padding:20px}}</style></head><body>
<main class="notice"><h1>No G12 national-exam repeaters found</h1>
@if($hasStudents)<p>No students matching the selected filters have a qualifying past G12 National Exam failure recorded in the system.</p>
@else<p>No Grade 12 students match the selected academic year, campus, exam language, and other filters.</p>@endif
<p>Check the campus and exam-language selections. If a student should appear, check their past academic-year G12 Student Exam Record and its result.</p>
<p>Repeating a school grade alone does not qualify. This list uses the most recent recorded past G12 National Exam result; passed, absent, and not-exam results are excluded.</p>
<div class="actions"><a href="{{ $returnUrl }}">Back to Select Exam Language</a><button type="button" onclick="window.close()">Close</button></div>
</main></body></html>
