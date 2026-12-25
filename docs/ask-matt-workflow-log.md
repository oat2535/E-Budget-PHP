# Ask-Matt Workflow Log

บันทึกทุกคำขอที่ผ่าน `/ask-matt` เพื่อดูย้อนหลังว่าแต่ละงานใช้ flow/skill อะไร ตัดสินใจอะไร และได้ผลอย่างไร
เพิ่มรายการใหม่ไว้ล่างสุด ดูขั้นตอนเลือก flow ได้ที่ `.claude/skills/ask-matt/SKILL.md` และ `AGENTS.md` §6

แต่ละรายการมี:
- **คำขอ**: สรุปสั้นๆ
- **Flow**: flow/skill ที่เลือก
- **การตัดสินใจ**: สิ่งที่ผู้ใช้เลือกหรือยืนยัน
- **ผลลัพธ์**: commit hash หรือสถานะ

---

## 2026-12-18 — Dashboard fullscreen พร้อมตัวกรอง
- **คำขอ**: ตอนกดเต็มหน้าจอใน Dashboard ให้มีตัวกรองสาขา, Cost Center และ Budget Year ด้วย และย้ายตัวกรองไปไว้ที่แถวหัวของโหมดเต็มจอ
- **Flow**: implement → tdd → code-review
- **การตัดสินใจ**: วางตัวกรองในแถวหัวของโหมดเต็มจอ
- **ผลลัพธ์**: `c1f1859` (main, uat)

## 2026-12-18 — Summary: ปุ่มเต็มหน้าจอ + ตัวกรอง Budget Year
- **คำขอ**: เพิ่มปุ่มเต็มหน้าจอทั้ง 5 หน้า Summary โดยมีตัวกรองสาขาและ Cost Center ในโหมดเต็มจอ และเพิ่มตัวกรอง Budget Year หน้า OVERVIEW เทียบกับปีก่อนหน้า (-1) ส่วนหน้าย่อยแสดงปีที่เลือก
- **Flow**: grill-with-docs → implement → tdd → code-review
- **การตัดสินใจ**: ขยายทั้งรายงานเป็นเต็มจอ, ใช้โมดูล fullscreen ร่วมกัน, ปีที่แสดงในตัวเลือกคือ "ปีงบที่สร้าง"
- **ผลลัพธ์**: `b3df0f0` (main, uat)

## 2026-12-18 — ปุ่มเมนู Summary ในแถบเต็มหน้าจอ
- **คำขอ**: ให้ปุ่ม OVERVIEW / VET / NON VET / FIX ASSET / EXPENSE อยู่ในแถบเต็มหน้าจอบรรทัดเดียวกัน
- **Flow**: implement → tdd → code-review
- **การตัดสินใจ**: ใช้ปุ่มเมนูแทนชื่อหน้า และเมื่อเปลี่ยนหน้าให้เปิดเต็มหน้าจอต่อ
- **ผลลัพธ์**: `fb349d9` (main, uat)

## 2026-12-18 — Commit ขึ้น GitHub
- **คำขอ**: commit และ push งานปุ่มเมนู Summary ในโหมดเต็มหน้าจอ
- **Flow**: none (ทำตาม AGENTS §1: push `main` แล้ว sync `main:uat`)
- **การตัดสินใจ**: ไม่ commit `app/Models/GlActualTemplate.php` (ต่างแค่ line ending) และไม่แตะ Production
- **ผลลัพธ์**: `fb349d9` (main, uat)

## 2026-12-18 — Dropdown พิมพ์ค้นหาได้ทันที + บันทึก workflow
- **คำขอ**: dropdown ทุกจุดต้องแสดงชัดว่าพิมพ์ค้นหาได้ (ตอนนี้ต้องลบข้อความเดิมก่อนพิมพ์) และให้บันทึก workflow ของ ask-matt ทุกครั้ง
- **Flow**: grill-with-docs → implement → tdd → code-review
- **การตัดสินใจ**:
  - ช่องในตารางใช้ตัวเลือกกลางใหม่ (`eb_cell_picker.js`)
  - Tom Select เพิ่มช่องค้นหาในรายการ (plugin `dropdown_input`)
  - บันทึก workflow ลงไฟล์นี้
- **ระหว่างทำ (ตัดสินใจเพิ่ม)**:
  - คลิกครั้งเดียวเปิดรายการได้ทุกตาราง ใช้ listener กลางตัวเดียว
  - กด Enter แล้วเลือกรายการแรกที่ตรงกับคำค้น
  - แก้บั๊กเดิม `onselection` ในหน้า GL Entry / Revenue
- **code-review**: แก้ข้อที่พบแล้ว
  - กดบนรายการแล้วรายการปิดเอง
  - `closeEditor` ไม่สนใจค่า `save`
  - toast ซ้ำในหน้า Adjustment
  - comment free-text ที่ไม่ตรงกับความจริง
  - dark theme ในโหมดเต็มจอ
  - contract test ของหน้า Summary
- **ผลลัพธ์**: ยังไม่ commit
  - test ผ่าน 163 ข้อ ไม่ผ่าน 5 ข้อ ซึ่งไม่ผ่านอยู่แล้วตั้งแต่ก่อนงานนี้
  - node unit test ผ่าน 9/9
  - ตรวจผ่าน Edge headless แล้ว

## 2026-12-18 — Bug: dropdown สาขา / Cost Center ในหน้าแก้ไขเอกสารไม่เปิดและค้าง
- **คำขอ**: ในหน้าแก้ไขเอกสาร กดช่องรหัสสาขาหรือ Cost Center แล้วตัวเลือกไม่แสดง และช่อง dropdown ค้าง
- **Flow**: diagnosing-bugs
- **feedback loop**: Edge headless เปิด popup แก้ไขจริงด้วย payload ของเอกสารจริง (`VET-202612-002`) แล้วกดช่อง ผลแรกเป็น red: `dropdownVisible:false`
- **สาเหตุ**: regression จาก `EbSelect.searchable`
  - plugin `dropdown_input` ย้ายโฟกัสไปที่ช่องค้นหาในรายการ แต่รายการอยู่ใน `<body>` (`dropdownParent:'body'`) นอก popup
  - focus trap ของ Bootstrap modal ดึงโฟกัสกลับ Tom Select จึงปิดรายการทันที
  - ยืนยันแล้ว: ปิด focus trap หรือถอด plugin ออก รายการเปิดได้ทั้งสองกรณี
- **แก้**: `EbSelect` ย้ายรายการของ select ที่อยู่ใน popup ไปไว้ใน element ของ popup และคำนวณตำแหน่งเอง
- **regression test**: repo ยังไม่มีชุดทดสอบที่รันในเบราว์เซอร์ จึงยังไม่มีจุดให้เขียน test ที่จับบั๊กนี้ได้จริง ใช้ loop ของ Edge headless ยืนยันแทน
- **ผลลัพธ์**: ยังไม่ commit
  - test ผ่าน 163 ข้อ ไม่ผ่าน 5 ข้อ ซึ่งไม่ผ่านอยู่แล้วตั้งแต่ก่อนงานนี้

## 2026-12-18 — Commit ขึ้น GitHub (dropdown ค้นหาได้ + แก้บั๊ก dropdown ใน popup)
- **คำขอ**: commit และ push งาน 2 รายการข้างบน
- **Flow**: none (ทำตาม AGENTS §1: push `main` แล้ว sync `main:uat`)
- **การตัดสินใจ**:
  - รวมเป็น commit เดียว เพราะบั๊ก popup เป็น regression ของงานที่ยังไม่ได้ release
  - ไม่ commit `app/Models/GlActualTemplate.php` (ต่างแค่ line ending)
  - ไม่แตะ Production
- **ผลลัพธ์**: commit "feat(ui): searchable pickers for every dropdown" (main, uat) ดู hash ได้จาก `git log`

## 2026-12-18 — ตั้งค่า repo สำหรับสกิล ask-matt ที่ติดตั้งระดับเครื่อง
- **คำขอ**: ติดตั้ง `/setup-matt-pocock-skills` และถามว่าโปรเจกต์ต้องทำอะไรเพิ่ม หลังติดตั้ง ask-matt ระดับเครื่อง (`~/.claude/skills`, `~/.claude/agents/workflow-agent.md` และ hook `UserPromptSubmit`)
- **Flow**: setup-matt-pocock-skills (ทำในหน้านี้ ไม่ใช้ agent)
- **การตัดสินใจ**:
  - issue tracker ใช้ Local markdown (`.scratch/<feature>/`) เพราะไม่มี gh CLI และ AGENTS §1 ให้ commit เข้า main โดยตรง
  - ใช้ triage label มาตรฐาน
  - domain docs เป็น single-context (`GLOSSARY.md` และ `docs/adr/`) ตาม template รุ่นระดับเครื่อง
  - ลบสกิลชุดเก่าใน repo (`.agents/skills/`, `.claude/skills/ask-matt/`) แล้วใช้รุ่นระดับเครื่องเป็นแหล่งเดียว พร้อมแก้ AGENTS §6
  - แก้ hook ระดับเครื่องให้นับ `AGENTS.md` ที่มีหัวข้อ Agent skills ด้วย
- **ผลลัพธ์**:
  - สร้าง `docs/agents/{issue-tracker,triage-labels,domain}.md`
  - เพิ่มหัวข้อ `## Agent skills` ใน AGENTS.md
  - commit "chore(agents): use the machine-wide ask-matt skills" ขึ้น main และ uat

## 2026-12-18 — ล้างสถานะ M ของ GlActualTemplate.php
- **คำขอ**: ถามว่าทำไมไม่ commit `app/Models/GlActualTemplate.php` แล้วสั่งให้แก้
- **Flow**: none (ทำในหน้านี้)
- **การตัดสินใจ**: เนื้อหาเหมือน HEAD ทุกตัวอักษร (blob `229fb21` ตรงกัน) ต่างกันแค่ไฟล์ในเครื่องเป็น LF ขณะที่ `core.autocrlf=true` จึงใช้ `git checkout --` เขียนไฟล์ใหม่เป็น CRLF โดยไม่ต้อง commit
- **ผลลัพธ์**: working tree สะอาด ไม่มี commit ส่วน log นี้ commit แยกเป็น "docs(ask-matt): log the GlActualTemplate line-ending cleanup" ขึ้น main และ uat

## 2026-12-18 — ถามวิธีดูว่า prompt ไหนใช้ workflow-agent
- **คำขอ**: จะรู้ได้อย่างไรว่าแต่ละ prompt ใช้ agent workflow หรือไม่ และปุ่มดูรายชื่อ agent อยู่ตรงไหน
- **Flow**: none (ตอบในหน้านี้)
- **การตัดสินใจ**: -
- **ผลลัพธ์**: อธิบายจุดสังเกต 3 อย่าง (บรรทัด Workflow Plan, แถว Agent ในแชต, คำสั่ง `/agents`) commit "feat(summary): move the fullscreen button into the filter card" ขึ้น main และ uat

## 2026-12-18 — ย้ายปุ่มเต็มหน้าจอของหน้า Summary มาไว้ใน card ตัวกรอง
- **คำขอ**: ย้ายปุ่มเต็มหน้าจอมาไว้ใน card เดียวกับตัวเลือกสาขา จัดตำแหน่งให้เห็นง่าย และเลือกสีปุ่ม
- **Flow**: implement → tdd → code-review
  - ขั้นวิเคราะห์ทำในหน้านี้
  - ขั้น implement, tdd และ code-review ส่งให้ **workflow-agent**
- **การตัดสินใจ** (ทำในหน้านี้):
  - ปุ่มอยู่ท้ายคอลัมน์ขวาของ card ตัวกรอง ตรงแนวล่างกับ select และอยู่ต่อจาก notes/legend
  - ใช้ `btn-primary` ขนาดปกติ ซึ่งเป็นสีเดียวกับปุ่มย่อหน้าจอในแถบเต็มจอ
  - บนมือถือปุ่มเต็มความกว้าง
  - เอาปุ่มออกจาก header และใช้ partial กลาง `summary_fullscreen_button`
- **ผลลัพธ์**:
  - agent แก้ `SummaryBreakdownTest` ให้ fail ก่อนแล้วผ่าน
  - `php artisan test` ได้ 163 ผ่าน และ 5 ไม่ผ่าน ทั้ง 5 ข้อไม่ผ่านอยู่ก่อนแล้ว
  - code-review แก้ 4 จุด: `:empty` ที่แพ้ `d-flex`, badge ล้นใต้ปุ่ม, `align-items` และหัวข้อ CSS
  - ตรวจด้วยภาพหน้าจอ Edge (light/dark ที่ 420–1500px)
  - commit "feat(summary): move the fullscreen button into the filter card" ขึ้น main และ uat

## 2026-12-18 — ย่อปุ่มเต็มหน้าจอและลบ legend ของหน้า Summary
- **คำขอ**: ย่อปุ่มเต็มหน้าจอให้เล็กลง ดูเหมาะสมและสวยงาม และลบข้อความ "“–” = ไม่มีรายการในเดือนนั้น · Total = รวม 12 เดือน"
- **Flow**: none (แก้ไม่กี่บรรทัด ทำในหน้านี้ ไม่ใช้ agent)
- **การตัดสินใจ**:
  - ใช้ `btn-sm` และ `shadow-sm` ขนาดเท่าปุ่มย่อหน้าจอในแถบเต็มจอ
  - ยกปุ่มขึ้น 2.5px ให้อยู่กลางแนวของ select ซึ่งวัดจริงได้ select 35px และปุ่ม 30px
  - เลิกขยายปุ่มเต็มความกว้างบนมือถือ
  - ลบ legend ออกจากหน้า breakdown ทั้ง 4 หน้า และลบ CSS `.bd-legend` ที่ไม่มีที่ใช้แล้ว
  - bump `summary.css` เป็น `_04` และ `summary_breakdown.css` เป็น `20261218_01`
- **ผลลัพธ์**:
  - ตรวจด้วยภาพหน้าจอ Edge ที่ 1500px
  - `php artisan test` ได้ผลเท่าเดิม
  - commit "feat(summary): move the fullscreen button into the filter card" ขึ้น main และ uat

## 2026-12-18 — คู่มือการใช้งาน (/manual) และปุ่ม "คู่มือ" บน navbar
- **คำขอ**: สร้างคู่มือการใช้งานทุกฟังก์ชันให้ user อ่านเข้าใจง่าย และเพิ่มปุ่มคู่มือบน navbar
- **Flow**: grill-with-docs (ทำในหน้านี้) → implement → tdd → code-review (**workflow-agent**)
  - agent หยุดกลางคันเพราะ rate limit 5 ชั่วโมง แล้วส่ง SendMessage ให้ทำต่อจากจุดเดิม
- **การตัดสินใจ**:
  - เป็นหน้าเว็บในระบบ (Markdown แยกไฟล์ + registry ใน `config/manual.php`)
  - ซ่อนหัวข้อที่ผู้ใช้ไม่มีสิทธิ์
  - ใช้ไอคอนและกรอบขั้นตอน ไม่ใช้ภาพหน้าจอ
  - ปุ่มเปิดแท็บใหม่ไปที่หัวข้อของหน้าปัจจุบัน
- **ผลลัพธ์**:
  - คู่มือมี 11 หัวข้อ
  - เพิ่ม `BudgetRoleService::isPrivilegedUser` เป็นจุดเดียวที่ตัดสินสิทธิ์ admin
  - cache HTML ด้วย key `manual:v{RENDER_VERSION}:{id}:{filemtime}`
  - `php artisan test` ได้ 172 ผ่าน และ 5 ไม่ผ่าน ทั้ง 5 ข้อไม่ผ่านอยู่ก่อนแล้ว
  - commit "feat(manual): add an in-app user manual with a navbar button" (และ "docs(agents): work inline by default") ขึ้น main และ uat
  - เรื่องที่ค้างให้ผู้ใช้ตัดสิน: เพิ่ม `league/commonmark` ใน composer.json หรือไม่ และเนื้อหาคู่มือบางจุดที่ยืนยันจากโค้ดไม่ได้

## 2026-12-18 — ลด token จากการใช้ ask-matt agent
- **คำขอ**: token ถูกใช้มากกว่าปกติหลังใช้ ask-matt agent จึงขอข้อแนะนำ แล้วสั่งให้ทำทั้ง 3 ข้อ
- **Flow**: none (ทำในหน้านี้ ไม่ใช้ agent)
- **การตัดสินใจ**:
  - A: hook ระดับเครื่องให้ทำในหน้านี้เป็นค่าเริ่มต้น ใช้ workflow-agent เฉพาะเมื่อผู้ใช้ขอหรือเป็นงานใหญ่หลายไฟล์/หลาย session
  - B: workflow-agent ใช้ `model: sonnet`
  - C: AGENTS §6 ให้งานเล็กทำ code-review รอบเดียวในหน้านี้ ครอบคลุมทั้ง Standards และ Spec
- **ผลลัพธ์**:
  - แก้ `~/.claude/settings.json` และ `~/.claude/agents/workflow-agent.md` ในเครื่อง ไม่อยู่ใน repo
  - แก้ `AGENTS.md`
  - ทดสอบว่า hook ยังรันได้ (exit 0)
  - commit "feat(manual): add an in-app user manual with a navbar button" (และ "docs(agents): work inline by default") ขึ้น main และ uat

## 2026-12-18 — ลบเนื้อหาเรื่องการอนุมัติออกจากคู่มือ
- **คำขอ**: ลบขั้นตอนที่เกี่ยวกับการอนุมัติออกจากคู่มือทั้งหมด เพราะยังไม่มี flow อนุมัติ
- **Flow**: none (ทำในหน้านี้ ไม่ใช้ agent)
- **การตัดสินใจ**:
  - ลบหัวข้อ "การอนุมัติเอกสาร" ออกจาก `admin.md`
  - ตารางสถานะใน `budget-list.md` เหลือ "ปกติ (ไม่มีป้าย)" กับ "ยกเลิก"
  - ใน `budget-list-edit.md` และ `faq.md` เปลี่ยนคำว่า "รออนุมัติ/อนุมัติแล้ว" เป็น "ยังไม่ถูกยกเลิก"
  - ลบคำว่า approve ออกจาก comment ใน `config/manual.php`
- **ผลลัพธ์**:
  - ค้นคำว่า "อนุมัติ" และ "approve" ใน `resources/manual` และ config ไม่เหลือแล้ว
  - UserManualTest ผ่าน 9/9
  - commit "feat(manual): add an in-app user manual with a navbar button" (และ "docs(agents): work inline by default") ขึ้น main และ uat

## 2026-12-18 — หน้าคู่มือแสดงเฉพาะคู่มือแบบเต็มจอ
- **คำขอ**: หน้าคู่มือแสดงเฉพาะคู่มือ ไม่มี sidebar/navbar และเต็มหน้าจอ
- **Flow**: none (ทำในหน้านี้ ไม่ใช้ agent)
- **การตัดสินใจ**:
  - สร้าง layout แยก `layouts/manual.blade.php` ไม่มี navbar, sidebar, session timer และ bootstrap JS
  - ยังใช้ธีมเดียวกับระบบ (localStorage `app-theme`) และยังมีปุ่มกลับขึ้นด้านบน
  - ลดระยะ sticky/anchor ที่เคยเผื่อไว้ให้ navbar
  - ลบ print rule ที่อ้างถึง navbar
  - bump `manual.css/js` เป็น `_02`
  - เพิ่มเทสต์ว่าหน้า `/manual` ไม่มี navbar/sidebar
- **ผลลัพธ์**:
  - `php artisan test` ได้ 173 ผ่าน และ 5 ไม่ผ่าน ทั้ง 5 ข้อไม่ผ่านอยู่ก่อนแล้ว
  - ตรวจด้วยภาพหน้าจอ Edge ที่ 1500px
  - commit "feat(manual): add an in-app user manual with a navbar button" (และ "docs(agents): work inline by default") ขึ้น main และ uat

## 2026-12-18 — ถามว่าตอนนี้ prompt ใช้แค่ ask-matt อย่างเดียวหรือไม่
- **คำขอ**: ยืนยันวิธีใช้งานหลังปรับ hook
- **Flow**: none (ตอบในหน้านี้)
- **การตัดสินใจ**: -
- **ผลลัพธ์**:
  - อธิบายว่า ask-matt เป็นตัวเลือก flow และยังเรียกสกิลอื่นตามงาน
  - hook ทำงานให้อัตโนมัติทุก prompt
  - ใช้ agent เมื่อสั่งเท่านั้น

## 2026-12-18 — ถามว่าโปรเจกต์อื่นใช้ ask-matt แบบนี้ได้หรือไม่
- **คำขอ**: ยืนยันว่าโปรเจกต์อื่นใช้การทำงานของ ask-matt แบบเดียวกันหรือไม่
- **Flow**: none (ตอบในหน้านี้)
- **การตัดสินใจ**: -
- **ผลลัพธ์**: อธิบายว่าส่วนไหนใช้ได้ทั้งเครื่อง และส่วนไหนเป็นของโปรเจกต์นี้เท่านั้น commit "docs(ask-matt): log the machine-wide rules setup" ขึ้น main และ uat

## 2026-12-18 — สร้าง ~/.claude/CLAUDE.md กฎระดับเครื่อง
- **คำขอ**: สร้าง `~/.claude/CLAUDE.md` พร้อมกฎ 3 ข้อ ให้ใช้ได้ทุกโปรเจกต์
- **Flow**: none (ทำในหน้านี้)
- **การตัดสินใจ**:
  - ตอบภาษาไทย
  - บันทึก workflow log ต่อ prompt ใน `docs/ask-matt-workflow-log.md` ของแต่ละโปรเจกต์
  - งานเล็กทำ code-review รอบเดียว
  - ถ้าขัดกัน ไฟล์ของโปรเจกต์มีลำดับเหนือกว่า
- **ผลลัพธ์**:
  - สร้างไฟล์ในเครื่อง (ไม่อยู่ใน repo)
  - อัปเดต memory ของโปรเจกต์ให้อ้างถึงไฟล์นี้
  - log นี้commit "docs(ask-matt): log the machine-wide rules setup" ขึ้น main และ uat

## 2026-12-18 — บั๊ก: กดหัวข้อท้าย FAQ ในสารบัญแล้วไม่มีอะไรเกิดขึ้น
- **คำขอ**: 6 หัวข้อท้ายของปัญหาที่พบบ่อย (พิมพ์ชื่อตำแหน่ง… ถึงต้องการพิมพ์คู่มือ…) กดแล้วไม่แสดงข้อมูล
- **Flow**: diagnosing-bugs (ทำในหน้านี้ ไม่ใช้ agent)
- **การตัดสินใจ**:
  - ตรวจแล้วลิงก์และ id ตรงกันทั้ง 47 รายการ จึงไม่ใช่สาเหตุ
  - วัดด้วย Edge headless พบว่าหัวข้อท้ายหน้าเลื่อนขึ้นบนสุดไม่ได้ (ค้างอยู่ที่ 115–592px) และสารบัญไม่ไฮไลต์หัวข้อที่กด
  - แก้โดยเพิ่มพื้นที่ว่างท้ายหน้า (`#manual-sections::after`, ซ่อนตอนพิมพ์)
  - `manual.js` จับ `hashchange` เพื่อไฮไลต์รายการในสารบัญและกระพริบหัวข้อที่กด
  - bump `manual.css/js` เป็น `_03`
- **ผลลัพธ์**:
  - probe ใน Edge: ทั้ง 6 หัวข้ออยู่ที่ 16px, ไฮไลต์ถูกต้อง และกระพริบครบ
  - เพิ่มเทสต์กันซ้ำ
  - `php artisan test` ได้ 174 ผ่าน และ 5 ไม่ผ่าน ทั้ง 5 ข้อไม่ผ่านอยู่ก่อนแล้ว
  - commit "fix(manual): let end-of-page headings reach the top and mark the picked entry" ขึ้น main และ uat

## 2026-12-18 — บั๊ก: กดหัวข้อในสารบัญแล้วไฮไลต์หลายส่วน
- **คำขอ**: เมื่อกดหัวข้อด้านซ้าย ให้ไฮไลต์เฉพาะหัวข้อที่เลือก ตอนนี้ไฮไลต์ส่วนอื่นด้วย (มีภาพประกอบ)
- **Flow**: diagnosing-bugs (ทำในหน้านี้ ไม่ใช้ agent)
- **การตัดสินใจ**:
  - วัดด้วย Edge แล้วพบว่า h3 ที่ถูกเลือกสูงจาก 28px เป็น 110px เพราะ `:target:before` ของธีม (styles.css) เพิ่มพื้นที่ 82px ไว้เผื่อ navbar กรอบกระพริบจึงคลุมย่อหน้าด้านบน
  - สารบัญไฮไลต์ทั้งหัวข้อหลักและหัวข้อย่อย
  - แก้โดยปิด `:target::before` เฉพาะใน `.manual-page` (ใช้ scroll-margin-top แทน)
  - ให้สารบัญไฮไลต์รายการเดียว คือหัวข้อย่อยถ้ามี ไม่อย่างนั้นใช้หัวข้อหลัก
  - bump `manual.css/js` เป็น `_04`
- **ผลลัพธ์**:
  - probe: หัวข้อสูง 28px คงที่ และไฮไลต์ 1 รายการ
  - หัวข้อท้าย FAQ ยังลงที่ 16px และกระพริบครบ
  - ขยายเทสต์กันซ้ำ
  - `php artisan test` ได้ 174 ผ่าน และ 5 ไม่ผ่าน ทั้ง 5 ข้อไม่ผ่านอยู่ก่อนแล้ว
  - commit "fix(manual): highlight only the picked entry" ขึ้น main และ uat

## 2026-12-18 — ถามว่า Sonnet 5.5 medium เพียงพอหรือไม่
- **คำขอ**: ถ้าเปลี่ยนไปใช้ Sonnet 5.5 effort medium จะพอสำหรับการใช้งานไหม
- **Flow**: none (ตอบในหน้านี้)
- **การตัดสินใจ**: -
- **ผลลัพธ์**: แนะนำให้ใช้ Sonnet medium เป็นค่าเริ่มต้น แล้วสลับเป็น Opus หรือ high เฉพาะงานยาก commit "docs(ask-matt): log the model and effort setup" ขึ้น main และ uat

## 2026-12-18 — เปลี่ยน effortLevel เป็น medium
- **คำขอ**: เปลี่ยน effortLevel ใน `~/.claude/settings.json` เป็น medium (ผู้ใช้สลับโมเดลเป็น Sonnet 5.5 ด้วย `/model`)
- **Flow**: none (ทำในหน้านี้)
- **การตัดสินใจ**: เปลี่ยนทั้งค่าหลักและค่าของ `claude-sonnet-5` และ `claude-opus-5-5`
- **ผลลัพธ์**: แก้ไฟล์ในเครื่อง ไม่อยู่ใน repo commit "docs(ask-matt): log the model and effort setup" ขึ้น main และ uat log นี้

## 2026-12-18 — เปรียบเทียบ Sonnet medium กับ Opus medium
- **คำขอ**: ถามว่าควรใช้ Sonnet medium หรือ Opus medium
- **Flow**: none (ทำในหน้านี้ เป็นคำถามให้คำแนะนำ)
- **การตัดสินใจ**: -
- **ผลลัพธ์**: ตอบคำแนะนำอย่างเดียว ไม่มีการแก้โค้ด (log อยู่ใน commit "fix(dashboard): follow the SN reference workbook and blank tax on loss months")

## 2026-12-21 — วิเคราะห์สูตร Dashboard เทียบ 2027_Budget SN_16.12.26.xlsx
- **คำขอ**: วิเคราะห์สูตรชีท Budget ปี 2027 ของไฟล์ SN เทียบกับคอลัมน์ Budget รายเดือน และ สัดส่วน % ใน Dashboard เพราะ GL บางแถวแสดงผลไม่ถูกต้อง
- **Flow**: diagnosing-bugs → tdd (ทำในหน้านี้ ไม่ใช้ workflow-agent)
- **การตัดสินใจ**: ผู้ใช้อนุมัติแผน: ย้าย 60700016 และ 61300006 ไปกลุ่ม growth + เอกสาร, เอา 61300001 ออกจากการประมาณการ, คำนวณ 61700001 = 20% ของกำไรก่อนภาษีรายเดือน (เฉพาะตอนประมาณการ)
- **ผลลัพธ์**: commit "fix(dashboard): follow the SN reference workbook and blank tax on loss months" (เทียบกับ Excel 158 แถวตรงทุกบาท, php artisan test ผ่าน 178 ล้ม 5 ข้อเดิม)

## 2026-12-21 — ภาษีเงินได้นิติบุคคล: เดือนขาดทุนให้ช่องว่าง
- **คำขอ**: ถ้ากำไร (ขาดทุน) ก่อนภาษีของเดือนใดติดลบ ให้ช่องภาษีเงินได้นิติบุคคลของเดือนนั้นเป็นค่าว่าง
- **Flow**: tdd (ทำในหน้านี้ ไม่ใช้ workflow-agent)
- **การตัดสินใจ**: ผู้ใช้อนุมัติแผน: ว่างทั้งยอดเดือนและ % รายเดือน, นับเป็น 0 ในยอดรวมและกำไรสุทธิ, H8 = 0 พอดียังแสดง 0, ว่างเป็นเซลล์ว่างทั้งบนหน้าจอและใน Export
- **ผลลัพธ์**: commit "fix(dashboard): follow the SN reference workbook and blank tax on loss months" (php artisan test ผ่าน 180 ล้ม 5 ข้อเดิม)

## 2026-12-21 — วิเคราะห์ยอด Dashboard สาขา SN ไม่ตรง Excel
- **คำขอ**: ตรวจว่าทำไมยอด Budget รายเดือน และ % ต่อรายได้รวม ใน Dashboard ไม่ตรงกับ 2027_Budget SN_16.12.26.xlsx โดยไม่แตะแถวภาษีเงินได้นิติบุคคล
- **Flow**: diagnosing-bugs (ทำในหน้านี้ ไม่ใช้ workflow-agent)
- **การตัดสินใจ**: ผู้ใช้เลือกแก้ที่ Excel แทน (ไม่แก้โค้ดและไม่แตะ DB)
- **ผลลัพธ์**: สาเหตุเดียวคือ % การโต ใน DB เก็บทศนิยม 2 ตำแหน่ง (growth_rate numeric(14,2)) ส่วน Actual, จำนวนเดือน และยอดเอกสารตรงกัน ส่งรายการ 42 GL ให้แก้คอลัมน์ G ใน Excel แล้ว ไม่มีการแก้โค้ดในรอบนี้

## 2026-12-21 — แก้ % การโต ในไฟล์ 2027_Budget SN_16.12.26.xlsx
- **คำขอ**: แก้ไฟล์ Excel ให้ใช้ % การโต เท่ากับค่าในระบบ (หลังผู้ใช้ปิดไฟล์ที่เปิดค้าง)
- **Flow**: none (ทำในหน้านี้)
- **การตัดสินใจ**: ตามที่ผู้ใช้เลือกรอบก่อน: แก้ที่ Excel แทนแก้ระบบ
- **ผลลัพธ์**: แก้ค่าคอลัมน์ G ชีท Budget ปี 2027 จำนวน 42 เซลล์ (แก้ XML ในไฟล์โดยตรง ส่วนอื่นไม่เปลี่ยน) ตั้ง fullCalcOnLoad ให้ Excel คำนวณใหม่ตอนเปิด สำรองไฟล์เดิมเป็น 2027_Budget SN_16.12.26.backup-20261221.xlsx (ไฟล์ xlsx ถูก gitignore ไม่เข้า git) ไม่มีการแก้โค้ด

## 2026-12-21 — แก้ % การโต ในไฟล์ 2027_Budget AP_16.12.26.xlsx
- **คำขอ**: แก้ไฟล์ AP แบบเดียวกับไฟล์ SN
- **Flow**: diagnosing-bugs → แก้ไฟล์ (ทำในหน้านี้)
- **การตัดสินใจ**: แก้เฉพาะ % การโต ตามแนวทางเดิม (แก้ที่ Excel แทนแก้ระบบ)
- **ผลลัพธ์**: ตรวจข้อมูล AP ใน DB (GLACT-202612-002): Actual, จำนวนเดือน และยอดเอกสารตรงกับไฟล์ ต่างเฉพาะ % การโต 42 GL แก้คอลัมน์ G ชีท Budget ปี 2027 จำนวน 42 เซลล์ ตั้ง fullCalcOnLoad ยืนยันว่าหลังแก้ยอดตรงกับ Dashboard จริงของ AP ทุกแถว (ไม่นับภาษี/FH8) สำรองไฟล์เดิมเป็น 2027_Budget AP_16.12.26.backup-20261221.xlsx ไม่มีการแก้โค้ด

## 2026-12-21 — ถาม: ยอดไม่ตรงเพราะทศนิยมของ สัดส่วน/ยอดขาย หรือ % การโต
- **คำขอ**: สอบถามว่าสาเหตุยอดไม่ตรง Excel มาจากทศนิยมของคอลัมน์ใด
- **Flow**: none (ทำในหน้านี้ ตอบคำถาม)
- **การตัดสินใจ**: -
- **ผลลัพธ์**: ตอบคำถามอย่างเดียว (สาเหตุคือ % การโต ไม่ใช่ สัดส่วน/ยอดขาย); committed in "fix(dashboard): use the sales ratio entered in the GL Actual Template"

## 2026-12-21 — Dashboard อ้างอิงสูตรชีท "Budget ปี 2027 (2)" ของไฟล์ V2
- **คำขอ**: ให้ Budget รายเดือนและ % ต่อรายได้รวมตรงกับชีท Budget ปี 2027 (2) ของไฟล์ 2027_Budget SN/AP_16.12.26_V2.xlsx
- **Flow**: diagnosing-bugs → tdd → inline review (ทำในหน้านี้)
- **การตัดสินใจ**: ใช้ สัดส่วน/ยอดขาย (sales_ratio) ที่กรอกใน GL Actual Template แทนการคำนวณจาก Actual ไม่แตะกฎภาษี 61700001
- **ผลลัพธ์**: ชีท (2) เปลี่ยน F/G เป็นค่าคงที่ที่ปัดแล้ว แก้ DashboardProjectionRules ให้ใช้ sales_ratio + growth_rate และส่ง sales_ratio จาก fetchGlActualTemplateForBranch; SN ตรงชีท (2) ทุกแถว, AP ต่าง 14 GL เพราะ sales_ratio ของ AP ในระบบเป็นทศนิยม 1 ตำแหน่ง (บัญชีต้องกรอกใหม่); committed in "fix(dashboard): use the sales ratio entered in the GL Actual Template"

## 2026-12-21 — workflow-agent ใช้ model ตาม session
- **คำขอ**: ถามว่า skill ของ ask-matt เปลี่ยน model ตาม session ไหม แล้วให้ workflow-agent ใช้ model ตาม session
- **Flow**: none (ทำในหน้านี้)
- **การตัดสินใจ**: เปลี่ยน `model: sonnet` เป็น `model: inherit` ใน ~/.claude/agents/workflow-agent.md (ไฟล์ machine-wide นอก repo)
- **ผลลัพธ์**: แก้แล้ว ไม่มีไฟล์ใน repo เปลี่ยนนอกจาก log นี้; committed in "fix(dashboard): use the sales ratio entered in the GL Actual Template"

## 2026-12-21 — แก้ข้อมูล GL Actual Template ให้ตรงชีท Budget ปี 2027 (2) (AP, SN)
- **คำขอ**: กำไร (ขาดทุน) ก่อนภาษีของ AP ไม่ตรงไฟล์ ให้แก้ข้อมูล Actual Template ในระบบให้ตรงไฟล์ทั้ง AP และ SN แล้วตรวจผลใหม่
- **Flow**: diagnosing-bugs → แก้ข้อมูล → ตรวจผล (ทำในหน้านี้)
- **การตัดสินใจ**: แก้เฉพาะ sales_ratio ด้วย UPDATE ข้อมูล (ไม่แตะโครงสร้างตาราง) สำรองข้อมูลและไฟล์ SQL ย้อนกลับก่อนแก้
- **ผลลัพธ์**: AP (GLACT-202612-002) แก้ sales_ratio 84 แถว (62 GL + 22 แถวสรุป) จากทศนิยม 1 เป็น 2 ตำแหน่งตามไฟล์ V2, SN ตรงอยู่แล้วไม่ต้องแก้; Dashboard ทั้ง AP และ SN ตรงชีท (2) ครบ 181 แถว รวม H8 และภาษี ไม่มีการแก้โค้ด; committed in "fix(dashboard): use the sales ratio entered in the GL Actual Template"

## 2026-12-21 — ถาม: หน้า Summary - Overview ตามยอด Dashboard และมีผลทุกสาขาไหม
- **คำขอ**: สอบถามว่าหน้า Summary - Overview เปลี่ยนตาม Dashboard ที่แก้แล้วไหม และการแก้อ้างอิงไฟล์ AP/SN มีผลกับทุกสาขาไหม
- **Flow**: none (ทำในหน้านี้ ตรวจโค้ดและข้อมูลแบบอ่านอย่างเดียว)
- **การตัดสินใจ**: -
- **ผลลัพธ์**: Summary ใช้ buildDashboardData ตัวเดียวกัน ตรวจ AP/SN แล้วยอดตรง Dashboard ทุกบรรทัด; สูตรใช้กับทุกสาขาที่มี GL Actual Template แต่ปี 2026 มีเฉพาะ AP และ SN สาขาอื่นยังแสดงยอดเอกสารอย่างเดียว; committed in "fix(dashboard): use the sales ratio entered in the GL Actual Template"

## 2026-12-21 — อัปเดตคู่มือตามการแก้ Dashboard / GL Actual Template
- **คำขอ**: อัปเดตหน้าคู่มือในสิ่งที่แก้ไขและเพิ่มเติม
- **Flow**: none (ทำในหน้านี้)
- **การตัดสินใจ**: -
- **ผลลัพธ์**: dashboard.md เพิ่ม "อ่านตัวเลขในตาราง" และ "ภาษีเงินได้นิติบุคคล"; gl-actual-template.md อธิบายว่าข้อมูลใช้ใน Dashboard/Summary และต้องกรอกทศนิยม 2 ตำแหน่ง; summary.md ระบุว่ายอดปีงบประมาณมาจาก Dashboard; faq.md เพิ่ม 2 คำถาม; UserManualTest ผ่าน; committed in "docs(manual): explain the dashboard projection, corporate tax and template precision"

## 2026-12-21 — เมนู ADMIN > Item Master
- **คำขอ**: เพิ่มเมนู ADMIN และหน้า Item Master แสดง เพิ่ม แก้ไข master_data_ebudget_budget_item_master พร้อม UX/UI ที่เป็นระเบียบและมืออาชีพ
- **Flow**: grill-with-docs → implement → tdd → inline review (ทำในหน้านี้)
- **การตัดสินใจ**: Layout แท็บตามหมวดย่อย + Modal; ลบได้เฉพาะ item ที่ยังไม่มีเอกสารใช้; เปลี่ยนชื่อได้ โดยแก้การบันทึกเอกสารให้บรรทัดเดิมที่ไม่ได้เปลี่ยน item ใช้ item_master_id เดิม (ไม่ยกเลิก FK ไม่ ALTER ตาราง); รายการที่มีเอกสารใช้เปลี่ยนหมวดย่อยไม่ได้
- **ผลลัพธ์**: commit "feat(admin): add an Item Master page to add, edit and delete item master rows" — middleware admin, ItemMasterService/Request/Controller, routes /admin/item-master และ /api/admin/item-master, หน้า view+JS+CSS, เมนู ADMIN ใน sidebar, BudgetService::resolveLineMasters ใช้ใน updateDocument, คู่มือ admin.md; เทสต์ใหม่ AdminItemMasterTest และ ItemMasterRenameDocumentEditTest (ทำใน transaction แล้ว rollback)

## 2026-12-21 — Item Master: GL ตามกฎ Add Budget และคอลัมน์ GL Code / GL Name
- **คำขอ**: ให้ GL ของ Item Master แยกตามประเภทเหมือนหน้า Add Budget เอาตัวเลือก GL ออกจากหน้าเพิ่ม/แก้ไข และเพิ่มคอลัมน์ GL Code / GL Name ในตารางรายการ
- **Flow**: grill-with-docs → implement → tdd → inline review (ทำในหน้านี้)
- **การตัดสินใจ**: ระบบกำหนด GL สินทรัพย์เองด้วย BudgetService::resolveEquipmentGlCode (เกณฑ์ 5,000 บาท; รถยนต์ 61300013, Renovate 61300008, Software 61300005) และไม่รับ GL จากหน้าจอ; VET 52000008 และ NON VET 60100001/60100002 แสดงตามกฎ Add Budget แต่ไม่บันทึกลงตาราง (คอลัมน์ GL มีช่องเดียว ห้าม ALTER); ข้อมูลเดิมไม่ UPDATE ตรง แต่แสดงป้าย "GL ไม่ตรงกฎ" และปรับเมื่อบันทึกใหม่; แผนและคำถามต้องเป็นภาษาไทย
- **ผลลัพธ์**: commit "feat(admin): add an Item Master page to add, edit and delete item master rows" — ItemMasterService (glCodeFor, glRule, glNames, gl_lines/gl_mismatch), ItemMasterRequest เอา validation GL ออก, Controller เลิกส่งรายการ GL ทั้งหมด, หน้า view/JS/CSS (กล่อง "GL ที่ระบบกำหนด", คอลัมน์ GL Code/GL Name, เอา Tom Select ออก, v=20261221_02), คู่มือ admin.md; AdminItemMasterTest 10 ข้อผ่าน

## 2026-12-21 — Item Master: เอาเรื่อง GL ออกทั้งหมด
- **คำขอ**: เอาป้าย "ตามกฎระบบ" / "GL ไม่ตรงกฎ" ออก ไม่ต้องตั้ง GL ที่ Item Master (หน้า Add Budget กำหนด GL ตามประเภทเอกสารเองอยู่แล้ว) และเอาคอลัมน์ GL Code / GL Name ออกจากตารางรายการ
- **Flow**: implement → tdd → inline review (ทำในหน้านี้)
- **การตัดสินใจ**: Item Master ไม่รับ ไม่บันทึก และไม่แสดง GL (แถวใหม่ GL ว่าง แถวเดิมคงค่าเดิม); ไม่ UPDATE ข้อมูลเดิมใน DB; เอากล่อง "GL ที่ระบบกำหนด" ใน Modal ออกด้วย; แทนที่งาน GL ของรายการก่อนหน้า
- **ผลลัพธ์**: commit "feat(admin): add an Item Master page to add, edit and delete item master rows" — ItemMasterService เอา glCodeFor/glRule/glNames และฟิลด์ GL ออก, JS/blade/CSS เอาคอลัมน์ ป้าย และกล่อง GL ออก (v=20261221_03), คู่มือ admin.md; AdminItemMasterTest เปลี่ยนเทสต์ GL เป็น "Item Master ไม่ตั้ง GL"; ระหว่างทำ sed ลบท้ายไฟล์ CSS เกินไป (ไฟล์ยังไม่อยู่ใน git) จึงกู้จากเนื้อหาเดิมใน transcript แล้วตรวจว่าส่วนต้นตรงกันและหน้าจอแสดงถูกต้อง

## 2026-12-21 — หน้าแก้ไขเอกสาร: บันทึกได้แม้ไอเทมในแถวเดิมถูกเปลี่ยนชื่อ
- **คำขอ**: ถ้าหน้าแก้ไขเอกสารมีแถวที่ไอเทมถูกเปลี่ยนชื่อใน Item Master เวลาบันทึกไม่ต้องตรวจชื่อไอเทม เพื่อให้บันทึกได้
- **Flow**: diagnosing-bugs → tdd → inline review (ทำในหน้านี้)
- **การตัดสินใจ**: แก้เฉพาะหน้าจอ (server รองรับอยู่แล้วผ่าน resolveLineMasters/unchangedSavedLine); ข้ามการตรวจ Dropdown เฉพาะแถวที่บันทึกไว้แล้วและชื่อยังเหมือนตอนโหลด (Position Adjustment ใช้ประเภท + ตำแหน่งเดิม/ใหม่ ตรงกับ key ของ server); แถวใหม่หรือแถวที่เปลี่ยนชื่อเองยังต้องเลือกจาก Dropdown
- **ผลลัพธ์**: commit "fix(budget-list): let edited documents save lines whose item was renamed" — budget_list.js เก็บชื่อที่โหลดมาต่อแถว และข้ามการตรวจเมื่อชื่อไม่เปลี่ยน (v=20261221_04), เพิ่มเทสต์ "แถวใหม่ที่ใช้ชื่อเก่าถูกปฏิเสธ", อัปเดตเทสต์ version ใน BudgetDocumentDetailTypesTest, หมายเหตุในคู่มือ budget-list-edit.md; php artisan test 194 ผ่าน 5 ไม่ผ่าน (baseline เดิม); ยังไม่ได้ทดสอบในเบราว์เซอร์จริง

## 2026-12-22 — ย้าย Dashboard เข้าไปเป็นปุ่มแรกของหน้า Summary
- **คำขอ**: นำหัวข้อ Dashboard มาใส่ที่หน้า Summary เป็นปุ่มไว้ด้านหน้าของ OVERVIEW
- **Flow**: implement → tdd → inline review (ทำในหน้านี้)
- **การตัดสินใจ**: ยุบเมนู Dashboard ที่แถบซ้ายออก รวมไว้ใต้ Summary (เมนู Summary active ในหน้า Dashboard); หน้า Dashboard แสดงแถบปุ่มชุดเดียวกันโดย DASHBOARD เป็นปุ่มที่เลือกอยู่; คง URL `/dashboard` เดิม
- **ผลลัพธ์**: commit "feat(summary): move the Dashboard into the Summary menu as the first button" — summary_menu partial เพิ่ม DASHBOARD ก่อน OVERVIEW (ไม่ส่งต่อโหมดเต็มหน้าจอ), แยก CSS แถบปุ่มเป็น summary_menu.css, summary_menu.js อ่านตัวกรองของหน้า Dashboard ได้ (พาสาขา/Cost Center/ปีไปด้วย), v=20261222_01; คู่มือ dashboard/summary/faq/getting-started; เทสต์ใหม่ 2 ข้อ + ปรับ 3 ข้อ; php artisan test 196 ผ่าน 5 ไม่ผ่าน (baseline เดิม); ภาพหน้าจอ headless Edge ทั้งสองหน้าถูกต้อง

## 2026-12-22 — อัปเดตคู่มือตามงานล่าสุด
- **คำขอ**: อัปเดตคู่มือให้ตรงกับงานที่แก้ไขล่าสุด (Item Master, บันทึกเอกสารที่ไอเทมถูกเปลี่ยนชื่อ, ย้าย Dashboard เข้า Summary)
- **Flow**: none — ตรวจและแก้คู่มือ (ทำในหน้านี้)
- **การตัดสินใจ**: -
- **ผลลัพธ์**: commit "fix(summary): keep fullscreen between Summary and Dashboard, match header colours, refresh manual" — ไล่ตรวจคู่มือทุกไฟล์เทียบกับ 3 commit ล่าสุด ส่วนใหญ่อัปเดตไปแล้วพร้อมแต่ละงาน เพิ่มที่ขาด: getting-started.md เพิ่มเมนู ADMIN > Item Master, summary.md บอกว่าเปิด Dashboard ด้วยปุ่ม DASHBOARD (ไม่มีการ์ด), comment ใน config/manual.php; UserManualTest 11 ผ่าน

## 2026-12-22 — เต็มหน้าจอค้างไว้เมื่อสลับ Summary ↔ Dashboard
- **คำขอ**: กดเต็มหน้าจอในหน้า Summary แล้วเปลี่ยนไปหน้า Dashboard ระบบออกจากโหมดเต็มจอ
- **Flow**: diagnosing-bugs → tdd → inline review (ทำในหน้านี้)
- **การตัดสินใจ**: ทำให้ใช้ได้ทั้งสองทาง — ตอน Dashboard เต็มหน้าจอให้มีแถบปุ่ม Summary ในหัวตารางด้วย
- **ผลลัพธ์**: commit "fix(summary): keep fullscreen between Summary and Dashboard, match header colours, refresh manual" — สาเหตุ: ปุ่ม DASHBOARD ไม่ส่งต่อโหมดเต็มจอ และกลไก keep เปิดได้เฉพาะกล่อง id เดียวกัน (summary-report ≠ dashboard-matrix-card); fullscreen_panel.js เพิ่ม `data-eb-fullscreen-target` (กล่องของหน้าปลายทาง), summary_menu partial ใส่ target ต่อปุ่ม, Dashboard มีแถบปุ่มในหัวตารางเฉพาะตอนเต็มจอ, ย้าย CSS `.bd-tabs--bar` ไป summary_menu.css ใช้ตัวแปร `--bd-bar-*` (Dashboard โทนน้ำเงิน รองรับ dark), v=20261222_02; คู่มือ dashboard.md/summary.md; เทสต์ใหม่ 1 ข้อ + ปรับ 1 ข้อ; ทดสอบ JS จริงด้วย headless Edge ทั้งสองทาง; php artisan test 197 ผ่าน 5 ไม่ผ่าน (baseline เดิม)

## 2026-12-22 — สีพื้นหลังหัวหน้า Summary = Dashboard และเปลี่ยนสี Item Master
- **คำขอ**: หน้า Summary (OVERVIEW / VET / NON VET / FIX ASSET / EXPENSE) ใช้สีพื้นหลังเดียวกับหน้า Dashboard และเปลี่ยนสีพื้นหลังหน้า Item Master ให้ต่างจาก Dashboard สวยงาม ชัดเจน
- **Flow**: none — ปรับ CSS (ทำในหน้านี้)
- **การตัดสินใจ**: Summary ใช้ gradient กรมท่า→น้ำเงินของ Dashboard (รวมหน้าแรกของ Summary ด้วย เพราะใช้หัวเดียวกัน) สีเน้นภายในหน้ายังเป็นเขียวอมฟ้าเหมือนเดิม; Item Master ใช้ม่วงเข้ม (violet) ทั้ง light/flat/dark และสีแท็บที่เลือก
- **ผลลัพธ์**: commit "fix(summary): keep fullscreen between Summary and Dashboard, match header colours, refresh manual" — summary.css เปลี่ยน --sm-hero/--sm-hero-flat, admin_item_master.css เปลี่ยน .im-hero และ --im-accent, v=20261222_03; ภาพหน้าจอ headless Edge ตรวจแล้ว; เทสต์ที่เกี่ยวข้องผ่าน

## 2026-12-22 — หน้าแรกของ Summary เพิ่มการ์ด DASHBOARD
- **คำขอ**: เมื่อเข้าหน้า Summary ครั้งแรก ให้มีการ์ด DASHBOARD ด้วย ตามภาพที่แนบ
- **Flow**: none — เพิ่มการ์ด (ทำในหน้านี้)
- **การตัดสินใจ**: การ์ด DASHBOARD เป็นใบแรก (ไอคอน bar-chart-2 เหมือนเมนูเดิม); 6 ใบ: จอกว้าง ≥1400px แถวเดียว, จอโน้ตบุ๊ก 3 ใบต่อแถว, แท็บเล็ต 2, มือถือ 1
- **ผลลัพธ์**: commit "feat(summary): add a DASHBOARD card to the Summary landing page" — summary_home.blade.php, SummaryTest ตรวจการ์ด 6 ใบเรียงตามเมนู, คู่มือ summary.md; ภาพหน้าจอ 1920/1400 ตรวจแล้ว; SummaryTest + UserManualTest ผ่าน

## 2026-12-22 — ปุ่มที่เลือกในแถบเต็มจอใช้สีน้ำเงินแบบ Dashboard
- **คำขอ**: หน้าเต็มจอ ปุ่ม OVERVIEW / VET / NON VET / FIX ASSET / EXPENSE ให้สีพื้นหลังเป็นสีเดียวกับหน้า Dashboard
- **Flow**: none — ปรับ CSS (ทำในหน้านี้)
- **การตัดสินใจ**: ปุ่มที่เลือกอยู่ในแถบเต็มจอของทุกหน้าใช้น้ำเงิน Dashboard (#1e3a8a, ธีมมืด #93c5fd) แทนเขียวอมฟ้า
- **ผลลัพธ์**: commit "style(summary): use the Dashboard blue for the current fullscreen menu button" — summary_menu.css กำหนด --bd-bar-accent / --bd-bar-on-accent ที่ :root และ theme-dark (ใช้ร่วมกันทุกหน้า), dashboard.css เอาค่าซ้ำออก, v=20261222_04; ภาพหน้าจอเต็มจอ light/dark ตรวจแล้ว; เทสต์ที่เกี่ยวข้องผ่าน

## 2026-12-23 — Add Budget: หน้าแรกการ์ด 3 กลุ่ม + แถบปุ่ม 2 ชั้น + เมนูซ้ายลิงก์เดียว
- **คำขอ**: ยุบเมนูย่อยใต้ Add Budget มาเป็นปุ่ม/การ์ดในหน้า Add Budget หน้าเดียวคล้ายหน้า Summary ออกแบบ UX/UI ให้สวย เป็นระเบียบ เห็นชัด
- **Flow**: grill-with-docs (AskUserQuestion) → implement → tdd → inline review (Standards + Spec) ทำในหน้านี้
- **การตัดสินใจ**: หน้าแรกเป็นการ์ดแยก 3 กลุ่ม (MANPOWER / FIX ASSET / OTHER EXPENSE), ทุกฟอร์มมีแถบปุ่ม 2 ชั้น (กลุ่ม + ฟอร์มในกลุ่ม + ปุ่ม "ทุกเมนู"), เมนูซ้ายเหลือลิงก์เดียวไป `/add_budget`; ข้อมูลเมนูไว้ที่เดียวใน `App\Support\AddBudgetMenu`; Budget Plan ยังซ่อน; GL Actual Template แสดงเฉพาะผู้มีสิทธิ์
- **ผลลัพธ์**: commit `f9869e8` feat(add-budget): replace the sidebar submenu with an Add Budget landing page and header menus — route `budget_add_home`, `BudgetCreateController::home()`, view หน้าแรก + partial แถบ 2 ชั้นใน 13 ฟอร์ม, `add_budget.css` (`v=20261223_01`), ลบ collapse JS ของเมนูซ้าย, ปรับคู่มือ 5 หัวข้อ + `config/manual.php`; `AddBudgetMenuTest` 5 ข้อผ่าน, ชุดเทสต์ทั้งหมด 202 ผ่าน / 5 ล้มเหลวเท่าข้อเดิมที่มีอยู่ก่อน

## 2026-12-23 — Add Budget: ปุ่มกลุ่มหน้าแรกกดแล้วไม่มีผล + ไอคอนหัวฟอร์มให้ตรงกับการ์ด
- **คำขอ**: หน้าแรก Add Budget กดปุ่ม MANPOWER / FIX ASSET / OTHER EXPENSE แล้วไม่มีอะไรเกิดขึ้น และไอคอนหน้าชื่อฟอร์มต้องการให้เหมือนไอคอนการ์ดในหน้าแรก
- **Flow**: diagnosing-bugs → tdd → inline review (Standards + Spec) ทำในหน้านี้
- **การตัดสินใจ**: สาเหตุ: ปุ่มเป็นลิงก์ #anchor แต่บนจอใหญ่การ์ดทั้งหมดอยู่ในจอแล้ว (scroll สูงสุด = 0) จึงไม่เลื่อน → เปลี่ยนเป็นปุ่มกรองกลุ่ม + ปุ่ม `ทั้งหมด` โดยเก็บค่าใน URL hash (รีโหลด/ย้อนกลับยังจำ, ไม่มี JS ก็ยังเป็นลิงก์กระโดด); ไอคอนหัวฟอร์มดึงจาก `AddBudgetMenu::icon()` ที่เดียวกับการ์ด
- **ผลลัพธ์**: commit `f9869e8` feat(add-budget): replace the sidebar submenu with an Add Budget landing page and header menus — `add_budget.js` ใหม่, `add_budget.css` `v=20261223_02`, ไอคอน 13 ฟอร์ม, คู่มือเริ่มต้นใช้งาน; AddBudgetMenuTest 6 ข้อผ่าน, ทั้งชุด 203 ผ่าน / 5 ล้มเหลวเท่าข้อเดิม

## 2026-12-23 — Add Budget: หน้าแรกยังไม่เลือกกลุ่ม + ปุ่มกลุ่มคนละสี
- **คำขอ**: เข้าหน้า Add Budget ครั้งแรกให้ยังไม่แสดงการ์ด แต่แสดงข้อความให้กดปุ่มกลุ่มด้านบน กดปุ่มแล้วแสดงเมนูย่อย (การ์ด) ของกลุ่มนั้น และปุ่มแต่ละกลุ่มใช้สีพื้นหลังต่างกัน
- **Flow**: inline (ตัดสินใจตามค่ามาตรฐาน) → tdd → inline review (Standards + Spec) ทำในหน้านี้
- **การตัดสินใจ**: เลือกกลุ่มด้วย `?group={key}` ฝั่ง server (ไม่ต้องใช้ JS, ไม่มีการกะพริบ, รีโหลด/ย้อนกลับ/แชร์ลิงก์ได้) แทนตัวกรอง hash เดิม → ลบ `add_budget.js` และปุ่ม `ทั้งหมด`; สีปุ่ม MANPOWER `#b45309`, FIX ASSET `#047857`, OTHER EXPENSE `#b91c1c` (ตัวอักษรขาวผ่าน 4.5:1) ปุ่มที่เลือกเป็นสีขาว ขอบสีกลุ่ม; ใช้สีเดียวกันในแถบปุ่มของหน้าฟอร์ม
- **ผลลัพธ์**: commit `f9869e8` feat(add-budget): replace the sidebar submenu with an Add Budget landing page and header menus — `add_budget.css` `v=20261223_03`, คู่มือ 5 หัวข้อปรับเป็น "กดปุ่มกลุ่ม แล้วเลือกการ์ด"; AddBudgetMenuTest 8 ข้อผ่าน

## 2026-12-23 — Add Budget: เมนูย่อยเป็นแถบปุ่มแทนการ์ด
- **คำขอ**: กดปุ่มกลุ่มในหน้า Add Budget แล้วให้แสดงเมนูย่อยเป็นแถบปุ่ม (แบบหน้าฟอร์ม) ไม่ต้องแสดงเป็นการ์ดแยก
- **Flow**: inline → tdd → inline review (Standards + Spec) ทำในหน้านี้
- **การตัดสินใจ**: เลือกกลุ่มแล้วแถวที่ 2 ในหัวหน้าแสดงปุ่มฟอร์มพร้อมไอคอน (มาร์กอัป `.ab-forms` เดียวกับหน้าฟอร์ม) ส่วนการ์ดด้านล่างเหลือข้อความ "เลือกเอกสารในกลุ่ม … จากแถบด้านบน"; ลบ CSS การ์ด/หัวกลุ่มที่ไม่ใช้แล้ว
- **ผลลัพธ์**: commit `f9869e8` feat(add-budget): replace the sidebar submenu with an Add Budget landing page and header menus — `add_budget.css` `v=20261223_04`, คู่มือเปลี่ยนคำว่า "การ์ด" เป็น "แถบ"; AddBudgetMenuTest 7 ข้อผ่าน, ทั้งชุด 204 ผ่าน / 5 ล้มเหลวเท่าข้อเดิม

## 2026-12-23 — ลบปุ่ม "ทุกเมนู", ลบการ์ดหน้าแรก Summary, ปุ่มที่เลือกเป็นสีเหลืองอำพัน
- **คำขอ**: นำปุ่ม `ทุกเมนู` ออก, หน้าแรก Summary เอาการ์ดเมนูออก, ปุ่มเมนูด้านบนที่ถูกกดให้สีพื้นหลังชัดเจนอ่านง่าย
- **Flow**: inline → AskUserQuestion (สีและขอบเขต) → tdd → inline review (Standards + Spec) ทำในหน้านี้
- **การตัดสินใจ**: ปุ่มที่เลือกสีเหลืองอำพัน `#fbbf24` ตัวอักษร `#0f172a` (ตัวแปร `--bd-tab-current` / `--bd-tab-on-current` ใน `summary_menu.css`) ใช้กับ Summary + Dashboard + แถบฟอร์ม Add Budget; ปุ่มกลุ่ม Add Budget คงสีส้ม/เขียว/แดง; แถบเต็มจอคงสีน้ำเงิน Dashboard; ปุ่มที่ไม่ได้เลือกมีพื้นขาวโปร่งแสง; หน้าแรก Summary เหลือข้อความ "ยังไม่ได้เลือกเมนู"; ลบ `--bd-tab-active` ที่ไม่ใช้แล้ว
- **ผลลัพธ์**: commit `f9869e8` feat(add-budget): replace the sidebar submenu with an Add Budget landing page and header menus — `summary_menu.css` `v=20261223_01`, `summary.css` `v=20261223_01`, `dashboard.css` `v=20261223_01`, `add_budget.css` `v=20261223_05`; คู่มือ summary.md + getting-started.md; ทั้งชุด 205 ผ่าน / 5 ล้มเหลวเท่าข้อเดิม

## 2026-12-23 — Budget List: หัวหน้าสีเขียวน้ำทะเล (teal)
- **คำขอ**: เปลี่ยนสีพื้นหลังหัวหน้า Budget List ให้สวยงามชัดเจน ไม่ซ้ำกับหน้า Add Budget
- **Flow**: none (เปลี่ยนสีเล็กน้อย) → tdd → inline review ทำในหน้านี้
- **การตัดสินใจ**: ใช้ teal ไล่สี `#042f2e → #0f766e → #0d9488` (Flat `#0f766e`, มืด `#021716 → #042f2e → #134e4a`) ไม่ซ้ำกับ Add Budget (น้ำเงิน-ม่วง), Summary/Dashboard (กรมท่า-น้ำเงิน), Item Master (ม่วง); ใส่ไว้ใน `<style>` inline ของ budget_list.blade.php ที่มีอยู่แล้ว จึงไม่ต้อง bump version
- **ผลลัพธ์**: commit style(budget-list): give the Budget List header its own teal colour — เทสต์ `test_budget_list_header_has_its_own_teal_colour` ผ่าน

## 2026-12-24 — Add Budget: เปลี่ยนกลุ่มในหน้าฟอร์มแล้วไม่เปิดฟอร์มแรกเอง
- **คำขอ**: อยู่ในฟอร์ม (เช่น VET Manpower) แล้วกดเปลี่ยนกลุ่มเป็น FIX ASSET ระบบเปิด Medical Equipment ให้เอง ต้องการให้แสดงหน้าว่างก่อน
- **Flow**: none (แก้ลิงก์) → tdd → inline review ทำในหน้านี้
- **การตัดสินใจ**: ปุ่มกลุ่มในแถบของหน้าฟอร์มลิงก์ไป `/add_budget?group={key}` (แถบฟอร์มของกลุ่ม + ข้อความ "เลือกเอกสารในกลุ่ม…") แทนฟอร์มแรกของกลุ่ม
- **ผลลัพธ์**: commit fix(add-budget): switching group on a form opens the group's form row, not its first form — partial `add_budget_menu`, AddBudgetMenuTest, คู่มือเริ่มต้นใช้งาน; ทั้งชุด 206 ผ่าน / 5 ล้มเหลวเท่าข้อเดิม

## 2026-12-25 — Item Master: เลือกหมวดย่อยแบบแถบ 2 ชั้นเหมือน Add Budget
- **คำขอ**: หน้า Item Master ส่วนเลือกหมวดย่อย ให้รูปแบบเหมือนหน้า Add Budget
- **Flow**: inline → tdd → inline review (Standards + Spec) ทำในหน้านี้
- **การตัดสินใจ**: ย้ายแท็บหมวดย่อยจากการ์ดขึ้นไปเป็นแถบ 2 ชั้นใต้ชื่อหน้า ชั้นบนปุ่มกลุ่ม `MANPOWER` / `FIX ASSET` (สีกลุ่มของ Add Budget, จาก `ItemMasterService::GROUPS` ตาม category_id) ชั้นล่างปุ่มหมวดย่อยพร้อมจำนวน ปุ่มที่เลือกสีเหลืองอำพัน; สลับในเบราว์เซอร์ (ข้อมูลโหลดครั้งเดียว) โหลดหน้าครั้งแรกเลือก VET ไว้เหมือนเดิม; กดเปลี่ยนกลุ่มแล้วยังไม่เลือกหมวดย่อย ตารางแสดง "เลือกหมวดย่อยในกลุ่ม … จากแถบด้านบน"; ใช้ CSS ร่วม `summary_menu.css` + `add_budget.css`
- **ผลลัพธ์**: commit feat(item-master): pick sub-categories like Add Budget, with its English names and icons — `admin_item_master.css` `v=20261225_01`, `admin_item_master.js` `v=20261225_01`, คู่มือ admin.md; ตรวจการกดด้วย Edge headless (--dump-dom) ครบทุกขั้น

## 2026-12-25 — Item Master: หมวดย่อยชื่ออังกฤษ + ไอคอน Add Budget, ช่องเลือกหมวดย่อยเป็น Tom Select
- **คำขอ**: ปุ่มหมวดย่อยแสดงเป็นภาษาอังกฤษ ไอคอนเหมือนหน้า Add Budget และช่องเลือก "หมวดย่อย" ในหน้าแก้ไขให้เหมือนตัวเลือกในหน้าอื่น
- **Flow**: inline → tdd → inline review (Standards + Spec) ทำในหน้านี้
- **การตัดสินใจ**: `ItemMasterService::SUB_CATEGORIES` ผูกแต่ละหมวดย่อยกับฟอร์ม Add Budget (`form`) แล้วเอาชื่อ/ไอคอนจาก `AddBudgetMenu::item()` ที่เดียว (ชื่อไทยจาก master data เก็บไว้เป็น tooltip `name`); ช่องเลือกในหน้าต่างแก้ไขใช้ Tom Select ผ่าน `EbSelect.searchable` แบ่ง optgroup `MANPOWER` / `FIX ASSET`; select เดิมยังเป็นค่าหลัก (value / change)
- **ผลลัพธ์**: commit feat(item-master): pick sub-categories like Add Budget, with its English names and icons — `admin_item_master.css` `v=20261225_02`, `admin_item_master.js` `v=20261225_02`, คู่มือ admin.md; ตรวจด้วย Edge headless (--dump-dom): เพิ่ม Item ค่าเริ่ม VET, เลือก CAR แล้วช่องราคาซื้อขึ้น
