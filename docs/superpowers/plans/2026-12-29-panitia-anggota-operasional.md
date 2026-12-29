# Menu Operasional Panitia Anggota

## Scope

Expose participant verification, class and facilitator assignment, attendance, operational uploads, task and score monitoring, and certificate generation to the Anggota role. Keep graduation approval/finalization with Ketua/PJ. Reuse current controllers and pages where possible.

## Tasks

1. Add a feature test proving Anggota can manage class assignments while PJ remains read-only and Keuangan remains forbidden. Run it red.
2. Change `CommitteeAccess::canManageClasses` to permit assigned Anggota or activity facilitators. Keep other learning-management permissions unchanged.
3. Replace only the `panitia:anggota` sidebar items with groups for Operasional Peserta, Pelaksanaan Kelas, and E-Sertifikat. Point entries only at existing routes or new Anggota section routes.
4. Add Anggota dashboard sections that reuse current activity payloads for classes, operations, tasks/scores, and certificates. Preserve assignment scoping in `panitiaPosition`.
5. Allow Anggota to submit certificates only through the existing finalized-graduation/TTE flow. Do not grant graduation decision or finalization permission.
6. Add/adjust feature tests for section access, certificate permissions, and menu destinations. Run the full relevant test suite, type check, build, and sloplint.
