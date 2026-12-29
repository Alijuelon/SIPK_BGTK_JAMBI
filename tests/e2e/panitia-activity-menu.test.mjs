import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';

const rolePages = [
    'Pj/Kegiatan.vue',
    'Ketua/Kegiatan.vue',
    'Anggota/Kegiatan.vue',
    'Keuangan/Kegiatan.vue',
];

for (const page of rolePages) {
    const source = readFileSync(`resources/js/pages/Panitia/${page}`, 'utf8');

    assert.doesNotMatch(source, /PanitiaActivityMenu/, `${page} must not use the popup menu anymore`);
    assert.doesNotMatch(source, /\{ key: '(pembelajaran|presensi|rtl|operasional|surat|kelulusan|peserta|keuangan)'/, `${page} must not build popup item arrays`);
    assert.match(source, /<Link[\s>]/, `${page} must link feature buttons to the activity detail tabs`);
    assert.match(source, /\/panitia\/kegiatan\/\$\{(?:a|row)\.id\}(?:\?menu=|`)/, `${page} must link to /panitia/kegiatan/{id}`);
}

assert.equal(existsSync('resources/js/components/PanitiaActivityMenu.vue'), false, 'popup menu component must be deleted');
const card = readFileSync('resources/js/components/PanitiaActivityCard.vue', 'utf8');
assert.match(card, /:href="`\/panitia\/kegiatan\/\$\{props\.activity\.id\}`"/, 'Masuk opens the dynamic activity view directly');
assert.doesNotMatch(card, /kegiatan\?kegiatan=/, 'Masuk must not target the old role activity page');
assert.doesNotMatch(
    readFileSync('resources/js/app.ts', 'utf8'),
    /new URLSearchParams\(window\.location\.search\)\.has\('embedded'\)/,
    'iframe embedded query switch must be removed',
);

const detail = readFileSync('resources/js/pages/Panitia/ActivityDetail.vue', 'utf8');
assert.match(detail, /<component[\s\S]*:is="activeSection"[\s\S]*:embedded="true"/, 'activity detail renders feature component inline');
assert.match(detail, /sectionComponents/, 'activity detail maps menus to section components');
assert.match(detail, /menuHref/, 'activity detail builds tab links with ?menu=');
assert.match(detail, /<header/, 'activity detail has an activity header');
assert.match(detail, /backHref/, 'activity detail has a back link to the role activity list');

const controller = readFileSync('app/Http/Controllers/PanitiaActivityController.php', 'utf8');
assert.match(controller, /public function show\(/, 'activity detail controller exposes show');
assert.match(controller, /PanitiaWorkspace::resolve\(/, 'controller resolves tabs from the position workspace');
assert.match(controller, /'pembelajaran' =>/, 'menus cover pembelajaran');
assert.match(controller, /'keuangan' =>/, 'menus cover keuangan');
assert.match(controller, /CommitteeAccess::position\(/, 'controller resolves the role position in the activity');

assert.match(
    readFileSync('routes/web.php', 'utf8'),
    /Route::get\('\/kegiatan\/\{activity\}', \[PanitiaActivityController::class, 'show'\]\)/,
    'detail route is registered in the panitia group',
);

const embeddedPages = [
    'resources/js/pages/Panitia/Learning.vue',
    'resources/js/pages/Attendance/Recap.vue',
    'resources/js/pages/Panitia/RtlCompliance.vue',
    'resources/js/pages/Panitia/Operations.vue',
    'resources/js/pages/Graduation/Index.vue',
    'resources/js/pages/Participants/Index.vue',
    'resources/js/pages/Finance/Index.vue',
    'resources/js/pages/OfficialDocuments/Index.vue',
];

for (const file of embeddedPages) {
    const source = readFileSync(file, 'utf8');

    assert.match(source, /embedded\?: boolean;/, `${file} accepts embedded prop`);
    assert.match(source, /embedded \? undefined :|v-if="!embedded"/, `${file} hides full-page chrome when embedded`);
    assert.match(source, /<Head\b[\s\S]*?v-if="!embedded"/, `${file} hides document title when embedded`);
}

assert.match(detail, /<Panel[\s\S]*aria-label="Menu kegiatan"[\s\S]*<\/Panel>/, 'menu tabs sit inside one card');

const access = readFileSync('app/Support/CommitteeAccess.php', 'utf8');
const canManageClasses = access.match(/function canManageClasses[\s\S]*?\n    }/)?.[0] ?? '';
const canManageLearning = access.match(/function canManageLearning[\s\S]*?\n    }/)?.[0] ?? '';
// D84: kelas & sesi dikelola Anggota panitia; tugas dan nilai tetap milik fasilitator.
assert.match(canManageClasses, /hasAnyPosition\([^)]*\['anggota'\]\)/, 'canManageClasses is anggota-only');
assert.doesNotMatch(canManageClasses, /isActivityFacilitator/, 'canManageClasses must not include facilitators');
assert.match(canManageLearning, /isActivityFacilitator/, 'canManageLearning is facilitator-only');
assert.doesNotMatch(canManageLearning, /hasAnyPosition/, 'canManageLearning must be facilitator-only');

const facilitatorDetail = readFileSync('resources/js/pages/Facilitator/ClassDetail.vue', 'utf8');
assert.match(facilitatorDetail, /key: 'kelas'/, 'facilitator page has a Kelas & Sesi tab');
assert.match(facilitatorDetail, /import Learning from '\.\.\/Panitia\/Learning\.vue'/, 'facilitator kelas tab reuses the learning page');
assert.match(
    readFileSync('app/Http/Controllers/FacilitatorDashboardController.php', 'utf8'),
    /'kelas' => app\(LearningScheduleController::class\)->payload/,
    'facilitator kelas tab resolves the learning payload',
);

const sharedRoutes = readFileSync('routes/web.php', 'utf8');
const sharedStart = sharedRoutes.indexOf("role:panitia,fasilitator'])->prefix('panitia')");
assert.notEqual(sharedStart, -1, 'shared panitia/fasilitator route group exists');
const sharedBlock = sharedRoutes.slice(sharedStart).split('});')[0];
assert.match(sharedBlock, /\/kegiatan\/\{activity\}\/kelas/, 'class routes allow facilitators');
assert.match(sharedBlock, /\/jadwal-sesi\/\{session\}/, 'session routes allow facilitators');
assert.match(
    readFileSync('app/Http/Controllers/LearningScheduleController.php', 'utf8'),
    /isActivityFacilitator\(auth\(\)->user\(\), \$activity->id\)/,
    'learning schedule page is viewable by facilitators',
);
