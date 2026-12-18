# SG Payroll 权限分级指南（v2.3.0）

适用模块：`sghr`（**SG HR & Payroll**，界面简称 SG Payroll）2.3.0 及以上。
本文档面向**模块管理员**：说明每个权限的含义、"本人 / 下属 / 全部"三个数据范围的规则、
菜单与页面的入口，以及按角色的推荐分配。文末附开发者 / Agent 调用说明。

---

## 一、核心规则（请先读这一节）

1. **没有权限就看不到模块。** 内部用户只要没有持有任何一项"能打开 SG Payroll 页面"的权限，
   顶部菜单 "SG Payroll"（中文 "新加坡薪资管理"）就不会出现；直接输入模块网址也会得到
   "Access denied"（403）。
   - 菜单的显示条件是"左侧菜单至少有一项入口对该用户开放"；**每个页面在入口处各自独立校验**，
     所以菜单里看不到的页面，直接输入网址同样被拒，菜单里的链接参数也无法扩大范围。
   - **"修改 / 删除"权限必须与"查看"权限一起授予。** 只有 `docs→delete`、`cv→write`、
     `cv→delete`、`rec→write`、`rec→delete` 而没有任何查看权限的用户看不到模块（这些权限
     只是附加能力）。唯一例外是 `docs→write`：它单独就能打开"员工文档"（新库
     `documents_list.php`）做上传，但打不开旧库列表 `employeedocs/index.php`。
2. **自助服务是一项权限，不是默认福利。** "查看自己的工资单 / IRAS 报表"、
   "修改本人档案"、"申请假期"、"提交报销" 都必须由管理员明确授予。所有权限默认
   不勾选；模块激活或重载时，新权限只会自动分配给 Dolibarr 管理员。
3. **外部用户永远拒绝。** 关联了第三方的联系人账号（外部用户）无论被授予什么权限，
   访问模块的任何页面都是 403。
4. **Dolibarr 管理员拥有"全部"范围。** `admin` 账号无需逐项勾选。
5. **三个数据范围：本人 / 下属 / 全部。** 同时持有多个级别时取最高者
   （全部 > 下属 > 本人）。
6. **"下属"的定义。** 组织架构中位于该用户之下的人，来源有两个：
   - Dolibarr 用户卡片上的 **上级（Hierarchical superior）**；
   - SG Payroll 员工档案上的 **Supervisor**。

   两个来源逐级向下递归，最多 10 层。**仅在组织架构里是上级不会带来任何权限**，
   必须同时授予"团队级"权限。
7. **查看分 3 级，编辑 / 审批分 2 级。** 编辑没有"本人"级：
   - 团队级审批永远**不包含本人**的记录（不能批自己的工资单 / 请假 / 报销）；
   - 公司级审批覆盖全体员工，**包括授权人本人的记录**（见第九节）。
8. **草稿工资单不对外。** 普通员工只能看到已批准 / 已付款的工资单和 AIS 记录；
   草稿只对"全部"查看级用户、以及有权处理该员工工资单的人（HR 或其团队审批人）可见。
9. **网址参数不决定权限。** `mode=own`、`fk_user=…` 只影响显示范围，而且只能把范围
   **缩小**到调用者的权限之内；越权访问一律返回 403。
10. **数据范围与公司实体一致。** 多公司（multicompany）模式下，每个实体有自己独立的
    权限与数据，不会跨实体读取。

---

## 二、权限清单（共 29 项）

权限页路径：**用户与组 → 用户 / 组 → 权限 → SG HR & Payroll**。

### 2.1 员工档案

| 权限（界面名称） | 代码标识 | ID | 效果 |
|---|---|---|---|
| 查看员工档案（全体员工）<br>Read employee payroll profiles (all employees) | `employee→read` | 501101 | 打开员工名册和任何员工的档案（身份资料、基本工资、银行账户）及其员工文档。**不包含**工资单、报销、请假记录。 |
| 创建/修改员工档案<br>Create/Modify employee payroll profiles | `employee→write` | 501102 | 新建与维护员工档案和职位历史、处理员工自助变更申请队列、员工文档的上传与删除。包含上一行的查看能力。新建 Dolibarr 用户还需要核心权限"创建/修改用户"。 |
| 修改本人员工档案（自助）<br>Modify own employee profile (Self-Service) | `employee→self_write` | 501103 | 只能修改本人的档案。敏感字段（工资、身份、银行资料）的修改进入队列，由 HR 批准后生效。 |

### 2.2 工资单

| 权限（界面名称） | 代码标识 | ID | 能查看谁 | 能处理谁 |
|---|---|---|---|---|
| 查看全部工资单（公司级，HR）<br>Consult ALL payslips (company-wide, HR) | `payroll→read` | 501111 | 全部（含本人） | —（只读） |
| 创建/批准全部工资单（公司级，HR）<br>Create/approve ALL payslips (company-wide, HR) | `payroll→approve` | 501112 | 全部（含本人） | 全部（含本人） |
| 查看下属的工资单（团队级）<br>Consult payslips of subordinates (team scope) | `payroll→read_team` | 501113 | 下属 + 本人 | —（只读） |
| 计算/批准下属的工资单（团队级）<br>Compute/approve payslips of subordinates (team scope) | `payroll→approve_team` | 501114 | 下属 + 本人 | 下属（不含本人） |
| 查看本人的工资单与 IRAS 报表（自助）<br>Consult own payslips and IRAS reports (Self-Service) | `payroll→read_own` | 501115 | 本人 | —（只读） |

**工资单流程中的权限细节**

- **创建工资批次（Payroll Run）、"Generate Drafts"、新建单个员工的工资单**：只有
  `payroll→approve`。团队审批人不能创建批次。
- **团队审批人**处理的是 HR 已生成的下属草稿：计算、修改、批准、撤销批准、删除、发送邮件。
- **已批准 / 已付款的工资单**只读；需要修改时先"撤销批准"（同样需要编辑权限）。
- **员工本人**："我的工资单"中预览 / 下载 PDF（仅已批准、已付款）；"我的 IRAS 报表"
  中查看本人的 AIS 记录。

### 2.3 IRAS / CPF 法定报表

| 权限（界面名称） | 代码标识 | ID | 效果 |
|---|---|---|---|
| 审核 AIS 记录<br>Review AIS records | `ais→review` | 501121 | **公司级**。AIS 页面：刷新、修改、批量审核、标记已审核；预扣税（IR37A）审核页。 |
| 确认 AIS 记录以申报 IRAS<br>Confirm AIS records for IRAS submission | `ais→confirm` | 501122 | **公司级**。确认单条或整批记录（归档 IR8A 表格）。 |
| 生成法定报表（IRAS）<br>Generate statutory exports (IRAS) | `export→iras` | 501131 | **公司级**。IR8A 批量导出（AIS XML、PDF）与 IR21 表格。 |
| 生成公积金缴款导出（CPF PAL）<br>Generate CPF contribution export (CPF PAL) | `export→cpf` | 501132 | **公司级**。CPF 审核页与 CPF 电子申报文件。 |

说明：这四项权限各自单独授予即可打开完整的 AIS 列表（只读），不需要再配
`payroll→read`。**银行 GIRO 付款文件**没有单独权限，需要 `payroll→approve`。

### 2.4 请假

请假记录保存在 Dolibarr 核心的 **Holiday（请假）** 模块中，需先启用该模块。

| 权限（界面名称） | 代码标识 | ID | 能查看谁 | 能处理谁 |
|---|---|---|---|---|
| 申请本人假期<br>Apply for own leave | `leave→apply` | 501141 | 本人 | 为本人提交申请 |
| 审批员工假期<br>Approve employee leave | `leave→approve` | 501142 | 全部（含本人） | 全部（含本人） |
| 审批下属的假期申请（团队级，不含本人）<br>Approve leave requests of subordinates (team scope, never own) | `leave→approve_team` | 501143 | 下属 + 本人 | 下属（不含本人） |
| 查看全部假期申请（公司级，只读）<br>Consult ALL leave requests (company-wide, read-only) | `leave→read` | 501144 | 全部 | —（只读） |

### 2.5 报销

报销记录保存在模块自己的表 `llx_sgpayroll_claims` 中，不依赖核心的 Expense Report 模块。

| 权限（界面名称） | 代码标识 | ID | 能查看谁 | 能处理谁 |
|---|---|---|---|---|
| 提交本人的费用报销<br>Submit own expense claims | `claims→submit` | 501151 | 本人 | 为本人提交；可删除本人尚未审批的报销 |
| 审批员工费用报销<br>Approve employee claims | `claims→approve` | 501152 | 全部（含本人） | 全部（含本人）：批准、拒绝、撤销批准、删除、批量批准 |
| 审批下属的费用报销（团队级，不含本人）<br>Approve expense claims of subordinates (team scope, never own) | `claims→approve_team` | 501153 | 下属 + 本人 | 下属（不含本人）：批准、拒绝、撤销批准、批量批准；**不能删除** |
| 查看全部费用报销（公司级，只读）<br>Consult ALL expense claims (company-wide, read-only) | `claims→read` | 501154 | 全部 | —（只读） |

### 2.6 沿用的旧权限：员工文档 / 简历 / 招聘

这三组权限来自并入本模块的 docsemployes、ecv、recrutement，权限 ID 保持不变。

| 权限（界面名称） | 代码标识 | ID | 效果 |
|---|---|---|---|
| 查看员工文档 / View employee documents | `docs→read` | 677720088 | **全员**。打开旧库列表 `employeedocs/index.php` 和新库 `documents_list.php` 中任何员工的文档。工资类文档另受工资单范围限制（见下方说明）。 |
| 添加/修改员工文档 / Add / modify employee documents | `docs→write` | 677720089 | 在两个库中上传 / 修改员工文档。单独持有时只能打开新库 `documents_list.php` 上传，打不开旧库列表。 |
| 删除员工文档 / Delete employee documents | `docs→delete` | 677720090 | 在两个库中删除员工文档。单独持有不打开任何页面。 |
| 查看简历与技能库 / View CV and skills library | `cv→read` | 190961110 | 打开 `cv/` 下的简历与技能库（简历卡片、学历、工作经历、语言、执照、资格、技能、搜索）。 |
| 编辑简历与技能库 / Edit CV and skills library | `cv→write` | 190961111 | 在简历与技能库中新增 / 修改。单独持有不打开任何页面。 |
| 删除简历与技能条目 / Delete CV and skills entries | `cv→delete` | 190961112 | 删除简历与技能条目。单独持有不打开任何页面。 |
| 查看招聘（职位、候选人）/ View recruitment (jobs, candidates) | `rec→read` | 999119990 | 打开招聘的全部页面：职位、候选人看板、申请列表、候选人卡片与联系方式、事件、高级搜索、报表、候选人的简历附件（`recruitment/cv/`）、数据字典。 |
| 编辑招聘（职位、候选人）/ Edit recruitment (jobs, candidates) | `rec→write` | 999119991 | 新增 / 修改职位、候选人、阶段、简历附件、字典。单独持有不打开任何页面。 |
| 删除招聘记录 / Delete recruitment records | `rec→delete` | 999119992 | 删除职位、候选人、阶段、简历附件、字典。单独持有不打开任何页面。 |

**说明**

- **工资类文档按工资单权限处理。** 无论在哪个库，名称或类型含 "payslip" / "IR8A" 的文档
  （工资单、IR8A 表格）都不是普通员工文档：
  - 查看需要该员工工资单**查看**范围（`payroll→read` / `read_team` / `read_own`）；
  - 归档（上传）、修改、删除需要该员工工资单**编辑**范围（`payroll→approve` / `approve_team`），
    即使同时持有 `docs→write` / `docs→delete` 也不行；新库上传时选择工资类类型的人必须是
    有编辑范围的人，否则类型会被改为 "Other"；
  - 没有归属员工的工资类记录只有公司级权限（`payroll→read` 查看、`payroll→approve` 修改，或 admin）能打开。
  - 判断依据是文档编号、文档类型名称和已存储的文件名；**名称里不含这两个词的工资类文件
    不会被识别**，请保持命名规范。
- **两个"简历"目录用的是不同的权限。** `cv/`（员工简历与技能库）用 `cv→read` / `cv→write` /
  `cv→delete`；`recruitment/cv/`（候选人投递的简历附件）属于招聘，用 `rec→read` / `rec→write` /
  `rec→delete`。
- **数据字典**（部门、申请标签、来源、学历、候选阶段）在"设置"菜单里只对 Dolibarr 管理员显示；
  直接输入网址时由 `rec→read`（查看）、`rec→write`（新增 / 修改）、`rec→delete`（删除）控制。
- **招聘模块设置页** `recruitment/admin/recrutement_setup.php` 和简历库设置页
  `cv/admin/cv_setup.php` 仅限 Dolibarr 管理员。

从 2.3.0 起，这三组的**查看**权限不再默认分配给新用户（之前会随模块激活自动授予
所有用户）。已经授出去的授权会保留，需要管理员自行收回（见第八节）。

---

## 三、菜单结构（单一入口）

整个模块只有一个顶部菜单 **SG Payroll**，进入后左侧分为五组。每一项只在用户持有
对应权限时才显示。

```
SG Payroll（新加坡薪资管理）                        → index.php（自动跳转到第一个可打开的页面）
├─ 我的薪资（My Payroll）                           ← 自助服务
│   ├─ 我的工资单（My Payslips）                    payslip_list.php?mode=own        工资单查看权限
│   ├─ 我的 IRAS 报表（My IRAS Reports）            iras_ais_review.php?mode=own     工资单查看权限
│   ├─ 我的请假（My Leave）                         leave_list.php                   leave→apply 或 leave→approve_team
│   ├─ 我的报销（My Expense Claims）                claims_list.php                  claims→submit 或 claims→approve_team
│   └─ 我的薪资门户（My Payroll Portal）            employee_portal.php              任一自助权限或工资单查看权限
├─ 员工（Employees）                              employee→read / write 或 docs→read（组标题）
│   ├─ 员工（Employees）                            employee_list.php                employee→read 或 write
│   ├─ 员工文档（Employee Documents，旧库）         employeedocs/index.php           docs→read
│   ├─ 候选人转员工（Candidate to Employee）        candidate_convert.php            employee→write 且 rec→read
│   └─ 员工变更申请（Change Requests, HR）          portal_requests.php              employee→write
├─ 招聘（Recruitment）                              rec→read 或 cv→read（组标题）
│   ├─ 职位（Job Positions）                       recruitment/index.php            rec→read
│   ├─ 候选人看板（Candidates）                    recruitment/candidates/kanban.php   rec→read
│   ├─ 申请列表（Applications）                    recruitment/candidates/index.php    rec→read
│   ├─ 简历管理（CV Management）                   cv/index.php                     cv→read
│   ├─ 高级搜索（Advanced search）                 recruitment/search.php           rec→read
│   └─ 报表（Reports）                             recruitment/rapports.php         rec→read
├─ 工资（Payroll）
│   ├─ 工资发放（Payroll Run）                      payslip_list.php                 payroll→read / approve / read_team / approve_team
│   ├─ 工资分析总览（Payroll Dashboard）            payroll_dashboard.php            payroll→read 或 approve
│   ├─ CPF & Levies                                 cpf_review.php                   payroll→read / approve 或 export→cpf
│   ├─ IRAS 税务申报（IRAS Submissions）            iras_ais_review.php              payroll→read / approve / read_team / approve_team，或 ais→review / confirm、export→iras
│   │   └─ 预扣税申报（WHT review）                 iras_wht_review.php              ais→review
│   ├─ MOM 劳工部申报（MOM Submissions）            mom_oed.php                      payroll→read 或 approve
│   │   ├─ 外国工人税（FWL Levy）                   mom_levy.php                     同上
│   │   └─ 合规检查（Compliance）                   mom_compliance.php               同上
│   ├─ 薪水发放（财务）＊                           /salaries/list.php               核心 Salaries 模块
│   ├─ 假期管理＊                                   /holiday/list.php                核心 Holiday 模块
│   ├─ 报销管理＊                                   /expensereport/list.php           核心 Expense Report 模块
│   ├─ 工时追踪＊                                   /projet/activity/index.php       核心 Project 模块
│   ├─ 员工文档（Documents，新库）                  documents_list.php               employee→read / write 或 docs→read / write
│   ├─ 请假申请（全体员工）                         leave_list.php                   leave→read 或 leave→approve
│   └─ 报销申请（全体员工）                         claims_list.php                  claims→read 或 claims→approve
└─ 设置（Setup）                                                                     仅 Dolibarr 管理员
    ├─ SG Payroll 设置 / CPF 费率表 / 成本中心 / 排班预设 / 法定费率
    └─ 部门 / 申请标签 / 来源 / 学历（数据字典）
```

＊ 标记的条目跳转到 **Dolibarr 核心页面**，除了左边的 SG Payroll 权限外还需要对应的
核心权限（薪水 `read`、请假 `read`、报销 `read`、项目 `read`）。这些核心权限能看到全部记录，
**不要授予普通员工**。

**组标题**："员工 / 招聘 / 工资"三个组标题链接到 `index.php?sggroup=…`，进入该组中该用户
有权打开的第一项（所以只持有 `cv→read` 的人点"招聘"会进入"简历管理"，而不是被拒绝的职位列表）；
"我的薪资"组标题直接进入薪资门户。

**落地页**：点击顶部菜单 "SG Payroll" 时，`index.php` 按左侧菜单顺序（我的薪资 → 员工 → 招聘 →
工资）找到用户有权打开的第一项并跳转。持有"全部 / 下属"工资单查看权限的人直接进入"工资发放"；
普通员工进入"我的工资单"（或按顺序：我的 IRAS 报表 → 我的请假 → 我的报销 → 薪资门户）。

---

## 四、页面与权限对照表

| 页面 | 所需权限 |
|---|---|
| `index.php` | 任一"能打开页面"的权限（与菜单显示条件相同）；否则模块不可见、直接访问返回 403 |
| `payslip_list.php` / `payslip_card.php` / `export/pdf_payslip.php` | 任一工资单查看权限；每条记录按范围校验，草稿另见规则 8；修改操作按编辑范围 |
| `payroll_dashboard.php`、`mom_oed.php`、`mom_levy.php`、`mom_compliance.php` | `payroll→read` 或 `payroll→approve`（公司级） |
| `cpf_review.php` | `payroll→read` / `payroll→approve` 或 `export→cpf` |
| `export/cpf_export.php` | `export→cpf` |
| `export/bank_giro_export.php` | `payroll→approve` |
| `export/pdf_summary.php`（工资汇总 PDF） | `payroll→read` 或 `payroll→approve` |
| `iras_ais_review.php` | 任一工资单查看权限（范围受限），或 `ais→review` / `ais→confirm` / `export→iras`（公司级） |
| `iras_wht_review.php`（预扣税） | `ais→review` |
| `export/pdf_ir8a.php` | `export→iras`，或该条记录的工资单查看权限 |
| `export/iras_ir8a_export.php`、`export/iras_ir21_export.php` | `export→iras` |
| `leave_list.php` | `leave→apply` / `leave→approve` / `leave→approve_team` / `leave→read` |
| `claims_list.php` | `claims→submit` / `claims→approve` / `claims→approve_team` / `claims→read` |
| `employee_list.php` | `employee→read` 或 `employee→write` |
| `employee_card.php` | `employee→read` / `employee→write`；或 `employee→self_write`（仅本人） |
| `employee_jobpos.php`（职位历史） | `employee→write` |
| `documents_list.php`（员工文档，新库） | 查看：`employee→read` / `write` 或 `docs→read` / `write`（全员）；其他自助用户仅限本人。上传：`employee→write` 或 `docs→write`；删除：`employee→write` 或 `docs→delete`。工资类文档另按工资单范围：查看需查看范围，上传 / 删除需编辑范围 |
| `employeedocs/index.php`（员工文档，旧库列表） | `docs→read`（全员）；工资类文档另需该员工工资单的查看范围 |
| `employeedocs/card.php`（旧库卡片） | 查看 `docs→read`；上传 / 修改 `docs→write`；删除 `docs→delete`；工资类文档另需该员工工资单的查看 / 编辑范围；写操作必须 POST + 令牌 |
| `employeedocs/get_info.php`（旧库表单的 AJAX） | `docs→write` |
| `employeedocs/type_document/*`（文档类型） | 查看 `docs→read`；新增 / 修改 `docs→write`；删除 `docs→delete` |
| `employeedocs/admin/*`、`employeedocs/cronjob.php` | 仅 Dolibarr 管理员 |
| `employee_portal.php` | 任一自助权限或工资单查看权限 |
| `portal_requests.php` | `employee→write` |
| `candidate_convert.php` | `employee→write` **且** `rec→read`；创建 Dolibarr 用户另需核心"创建/修改用户" |
| `recruitment/` 下的职位、候选人、搜索、报表页面（`index.php`、`card.php`、`employe.php`、`postes.php`、`search.php`、`rapports.php`、`candidates/**`、`z-actions/**`、`export/**`） | `rec→read`；新增 / 修改 `rec→write`；删除 `rec→delete` |
| `recruitment/cv/**`（候选人简历附件） | `rec→read`；新增 / 修改 `rec→write`；删除 `rec→delete` |
| `recruitment/{departments,tags,sources,etapescandidature}/`、`recruitment/candidates/degrees/`（数据字典） | `rec→read`；新增 / 修改 `rec→write`；删除 `rec→delete`（菜单中仅管理员可见） |
| `recruitment/js/recruitment.js.php`（前端脚本） | `rec→read` 或 `cv→read`（仅输出脚本与字典数据，不含候选人资料） |
| `recruitment/candidates/ajax/getMajors.php`（专业下拉） | `rec→read`；必须 POST + 令牌 |
| `recruitment/admin/recrutement_setup.php` | 仅 Dolibarr 管理员 |
| `cv/**`（简历与技能库） | `cv→read`；新增 / 修改 `cv→write`；删除 `cv→delete`；`cv/admin/cv_setup.php` 仅管理员 |
| `reload_menus.php`、`repair_menus.php`、`admin/*.php` | 仅 Dolibarr 管理员（`repair_menus.php` 已停用，只跳转到 `reload_menus.php`） |

---

## 五、按角色推荐分配

### 1. 普通员工（仅自助）

| 权限 | 勾选 |
|---|---|
| `payroll→read_own` 查看本人的工资单与 IRAS 报表 | ✅ |
| `employee→self_write` 修改本人员工档案 | ✅ |
| `leave→apply` 申请本人假期 | ✅ |
| `claims→submit` 提交本人的费用报销 | ✅ |
| 其他全部 | ❌ |

效果：看到 "SG Payroll → 我的薪资"，只能看到自己的数据。看不到任何同事的工资单、
请假、报销和档案。

### 2. 直属主管 / 经理（本人 + 下属）

在"普通员工"的基础上增加：

| 权限 | 勾选 |
|---|---|
| `payroll→read_team` 查看下属的工资单 | ✅ |
| `payroll→approve_team` 计算/批准下属的工资单 | 需要审批下属工资单时 |
| `leave→approve_team` 审批下属的请假 | ✅ |
| `claims→approve_team` 审批下属的报销 | ✅ |

**前提**：必须在 Dolibarr 用户卡片或员工档案上把下属的"上级 / Supervisor"设为该主管，
否则团队级权限看不到任何人。团队审批人**不能**创建工资批次，也**不能**批准自己的任何申请。

### 3. HR 薪资专员（公司级）

| 权限 | 勾选 |
|---|---|
| `employee→read`、`employee→write` | ✅ |
| `payroll→read`、`payroll→approve` | ✅ |
| `leave→approve` | ✅ |
| `ais→review`、`ais→confirm` | ✅ |
| `export→cpf`、`export→iras` | ✅ |
| `docs→write`（员工文档维护） | 可选 |
| 自助权限（本人） | 可选 |

### 4. HR 只读 / 审计

| 权限 | 勾选 |
|---|---|
| `employee→read` | ✅ |
| `payroll→read` | ✅ |
| `leave→read`、`claims→read` | ✅ |
| 其他 | ❌ |

效果：可查看全部记录（含草稿），没有任何审批按钮。

### 5. 财务

| 权限 | 勾选 |
|---|---|
| `payroll→read`（核对工资单） | ✅ |
| `payroll→approve`（**仅当**财务负责生成银行 GIRO 付款文件） | 视分工 |
| `claims→approve`（审批报销） | ✅ |
| `export→iras`、`export→cpf`（法定申报文件） | ✅ |
| `ais→confirm`（年度 AIS 确认） | 视分工 |

### 6. 招聘人员

| 权限 | 勾选 |
|---|---|
| `rec→read`、`rec→write` | ✅ |
| `cv→read`、`cv→write` | ✅ |
| `employee→write`（候选人转员工时需要；同时才能打开候选人转员工页面） | 视分工 |

### 7. 业务管理员（非 Dolibarr admin）

按需勾选 HR 薪资专员 + 财务的全部权限；`rec / cv / docs` 的删除权限按需。

### 快速对照表

| 权限 | 员工 | 经理 | HR 薪资 | HR 只读 | 财务 | 招聘 |
|---|:---:|:---:|:---:|:---:|:---:|:---:|
| `payroll→read_own` | ✅ | ✅ | — | — | — | — |
| `payroll→read_team` | ❌ | ✅ | — | — | — | — |
| `payroll→approve_team` | ❌ | 可选 | — | — | — | — |
| `payroll→read` | ❌ | ❌ | ✅ | ✅ | ✅ | ❌ |
| `payroll→approve` | ❌ | ❌ | ✅ | ❌ | 视分工 | ❌ |
| `employee→self_write` | ✅ | ✅ | 可选 | ❌ | 可选 | ❌ |
| `employee→read` | ❌ | ❌ | ✅ | ✅ | 可选 | ❌ |
| `employee→write` | ❌ | ❌ | ✅ | ❌ | ❌ | 视分工 |
| `ais→review` | ❌ | ❌ | ✅ | ❌ | 可选 | ❌ |
| `ais→confirm` | ❌ | ❌ | ✅ | ❌ | 视分工 | ❌ |
| `export→iras` | ❌ | ❌ | ✅ | ❌ | ✅ | ❌ |
| `export→cpf` | ❌ | ❌ | ✅ | ❌ | ✅ | ❌ |
| `leave→apply` | ✅ | ✅ | 可选 | ❌ | 可选 | ❌ |
| `leave→approve_team` | ❌ | ✅ | — | — | — | — |
| `leave→approve` | ❌ | ❌ | ✅ | ❌ | ❌ | ❌ |
| `leave→read` | ❌ | ❌ | — | ✅ | ❌ | ❌ |
| `claims→submit` | ✅ | ✅ | 可选 | ❌ | 可选 | ❌ |
| `claims→approve_team` | ❌ | ✅ | — | — | — | — |
| `claims→approve` | ❌ | ❌ | 可选 | ❌ | ✅ | ❌ |
| `claims→read` | ❌ | ❌ | — | ✅ | — | ❌ |
| `rec→read` / `cv→read` | ❌ | ❌ | 可选 | ❌ | ❌ | ✅ |

建议用 **Dolibarr 用户组**按角色统一授权，新员工加入对应组即可。

---

## 六、"下属"关系的维护

团队级权限依赖组织架构。两种设置方式任选其一（都生效，取并集）：

1. **Dolibarr 用户卡片**：用户 → 选中下属 → "上级（Hierarchical superior）"选择主管。
2. **SG Payroll 员工档案**：员工 → 员工档案 → "Supervisor"选择主管。

支持多级：A 是 B 的上级、B 是 C 的上级，则 A 的下属包含 B、C。

---

## 七、点击顶部菜单后进入哪里

| 用户持有的权限 | 落地页 |
|---|---|
| `payroll→read` / `payroll→approve` / `payroll→read_team` / `payroll→approve_team` | 工资发放（Payroll Run） |
| `payroll→read_own` | 我的工资单 |
| 仅 `leave→apply`（或 + `leave→approve_team`） | 我的请假 |
| 仅 `claims→submit`（或 + `claims→approve_team`） | 我的报销 |
| 仅 `employee→self_write` | 我的薪资门户 |
| 仅 `employee→read` / `write` | 员工 |
| 仅 `leave→read` / `leave→approve` | 请假申请（全体员工） |
| 仅 `claims→read` / `claims→approve` | 报销申请（全体员工） |
| 仅 `export→cpf` | CPF & Levies |
| 仅 `ais→review` / `ais→confirm` / `export→iras` | IRAS 税务申报 |
| 仅 `docs→read` | 员工文档（旧库列表） |
| 仅 `docs→write` | 员工文档（新库 `documents_list.php`） |
| 仅 `rec→read` | 职位（Job Positions） |
| 仅 `cv→read` | 简历管理（CV Management） |
| 只有"修改 / 删除"权限（`docs→delete`、`cv→write`、`cv→delete`、`rec→write`、`rec→delete`），没有查看权限 | 看不到 SG Payroll 菜单 |
| 没有任何上述权限 | 看不到 SG Payroll 菜单 |

---

## 八、升级到 2.3.0 后的操作步骤

1. **上传模块文件**（包含新增的 `index.php`）。
2. **重建菜单与权限**：Dolibarr 管理员在浏览器打开一次
   `/custom/sghr/reload_menus.php`，点击 **立即重建**（英文界面 **Rebuild now**）。
   - 多公司模式下**每个实体各执行一次**（先切换到对应实体）。
   - 作用：重建左侧菜单（旧的独立菜单 "My Payroll" 并入 SG Payroll）、登记新增的 9 项
     权限并自动授予管理员、刷新模块的挂钩 / 触发器 / 样式声明。
   - **不影响**：模块设置值、定时任务、任何业务数据。
   - 勾选页面上的选项 **"同时移除旧版读取权限（员工文档、简历、招聘）"**
     （`SghrReloadRevokeLegacyRead`）会删除**非管理员用户**身上的
     `docs→read`、`cv→read`、`rec→read` 三项（升级前它们被自动授予了所有用户，不收回的话
     普通员工仍然看得到 SG Payroll 菜单和员工文档 / 招聘数据）。不勾选则只重建菜单和权限。
     通过**用户组**授予的这三项不会被自动收回，需要在组权限页手动取消。
   - 这一步与"禁用再启用模块"等价，但更安全，推荐始终使用本工具。
3. **分配权限**（建议用用户组）：
   - 员工组：`payroll→read_own`、`employee→self_write`、`leave→apply`、`claims→submit`
   - 经理：员工组 + `payroll→read_team`、`leave→approve_team`、`claims→approve_team`
     （需要时加 `payroll→approve_team`），并维护"上级 / Supervisor"关系
   - HR / 财务 / 招聘：见第五节
4. **验证**：用一个普通员工账号登录，确认只看得到 "我的薪资"，且列表中只有本人的数据。

---

## 九、已知的设计取舍（需管理层知悉）

- **公司级审批人可以批准自己的记录。** 持有 `payroll→approve`、`leave→approve`、
  `claims→approve` 或 admin 的人，对自己的工资单 / 请假 / 报销也有审批权。
  团队级权限则严格排除本人。如需在公司级也禁止"自批"，请提出，属于业务规则变更。
- **团队审批人不能创建工资批次。** 批次始终由 HR（公司级编辑）生成，主管只处理已存在的草稿。
- **`employee→read` 能看到全员的档案与员工文档**（身份、基本工资、银行账户），但不包含
  工资单、请假、报销。授予前请确认这是该岗位需要的。
- **`ais→review` / `ais→confirm` / `export→iras` 是公司级权限**，单独授予即可看到全员 AIS 记录。
- **核心页面不受 SG Payroll 的范围限制**：薪水发放、假期管理、报销管理、工时追踪四个
  跳转条目打开的是 Dolibarr 核心页面，其数据范围由核心权限决定。
- **员工文档权限不包含工资类文档的归档。** 在旧库 `employeedocs/` 中新建、修改、删除名称含
  "payslip" / "IR8A" 的记录（包括把普通记录改成这种名称，或把这种记录改挂到别的员工名下），
  必须有该员工工资单的**编辑**范围；新库上传时 PAYSLIP / IR8A 类型只对有编辑范围的人提供，
  其他人选了也会按 "Other" 保存。因此只持有 `docs→write` / `docs→delete`、没有工资单审批权限的
  人不能归档或删除工资单 / IR8A。
- **工资类文档的识别只看名称，没有持久标记。** 旧库没有"这是工资单"的字段，只能按文档编号、
  文档类型和已存储的文件名判断。已经有工资单编辑范围的人可以把一条工资类记录改成普通名称，
  改完之后它就是普通员工文档，不再受工资单范围保护。请保持命名规范，并只把工资单编辑权限
  授予可信的人。

---

## 十、开发者 / Agent 说明

所有范围判断集中在 `custom/sghr/lib/sghr.lib.php`。外部脚本或 Agent **不要自行拼接
权限条件**，调用以下函数即可，页面入口也必须使用它们：

| 函数 | 返回 | 用途 |
|---|---|---|
| `sghr_get_scope($db, $user, $domain, $action = 'view')` | `'all'` / `'sub'` / `'own'` / `''` | 当前用户在某个领域（`'payroll'`、`'leave'`、`'claims'`）的查看或编辑范围；`''` 表示无权 |
| `sghr_get_payroll_scope($db, $user, $action = 'view')` | 同上 | 工资单领域的简写 |
| `sghr_has_selfservice_access($db, $user)` | `bool` | 是否可进入自助门户 |
| `sghr_can_view_user($db, $user, $domain, $targetUserId)` | `bool` | 能否查看某人的记录 |
| `sghr_can_edit_user($db, $user, $domain, $targetUserId)` | `bool` | 能否修改 / 审批某人的记录 |
| `sghr_can_view_payroll_line($db, $user, $targetUserId, $status)` | `bool` | 能否查看单条工资单 / AIS 行（含草稿规则） |
| `sghr_get_subordinate_ids($db, $userId)` | `int[]` | 下属用户 ID（已缓存，不含本人） |
| `sghr_restrict_sql($db, $user, $domain, $action, $field)` | SQL 片段 | 追加到列表查询的 `WHERE` 之后；无权时返回 ` AND 1 = 0` |
| `sghr_payroll_hide_draft_sql($db, $user, $ownerField, $statusField)` | SQL 片段 | 列表中隐藏无权查看的草稿 |
| `sghr_can_view_employee_documents($db, $user, $fkUser)` | `bool` | 能否打开某人的员工文档 |
| `sghr_user_has_right($user, $perm)` | `bool` | 单项权限判断，`$perm` 形如 `'payroll->read'`（含管理员旁路） |
| `sghr_user_has_any_right($user, $perms)` | `bool` | 多项权限中任一成立 |
| `sghr_user_is_in_entity_scope($db, $userId)` | `bool` | 目标用户是否属于当前实体（多公司隔离，结果带缓存） |
| `sghr_can_view_payroll_user($db, $user, $targetUserId)` | `bool` | 能否查看某人的工资单 / AIS / 工资类文档（目标为空时一律 `false`） |
| `sghr_can_edit_payroll_user($db, $user, $targetUserId)` | `bool` | 能否修改 / 审批某人的工资单 / 工资类文档（同上） |
| `sghr_allowed_userids($db, $user, $domain, $action = 'view')` | `int[]` / `null` | 可见用户 ID 列表；`null` 表示全部 |
| `sghr_payroll_allowed_userids($db, $user, $action = 'view')` | 同上 | 工资单领域的简写 |
| `sghr_payroll_restrict_sql($db, $user, $action, $field)` | SQL 片段 | 工资单列表的范围条件 |
| `sghr_is_payroll_document($docType, $filePath, $docLabel)` | `bool` | 新库中某份文档是否工资类 |
| `sghr_payroll_document_sql_exclude($prefix = '')` | SQL 片段 | 新库列表中排除工资类文档的条件 |
| `sghr_is_legacy_payroll_document($number, $typeName, $fileNames = '')` | `bool` | 旧库中某条记录是否工资类（按编号、类型名、已存储文件名判断） |
| `sghr_legacy_payroll_document_sql()` | SQL 片段 | 匹配旧库工资类记录的条件 |
| `sghr_legacy_payroll_document_hide_sql($db, $user)` | SQL 片段 | 旧库列表 / 角标中隐藏无权查看的工资类记录；可见 ID 为空时默认全部隐藏 |
| `sghr_can_access_legacy_payroll_document($db, $user, $targetUserId, $action = 'view')` | `bool` | 能否查看 / 修改旧库中的工资类记录；没有归属员工的记录只有公司级范围能访问 |
| `sghr_legacy_data_dir($legacyModule, $entity = 0)` | `string` | 旧库文件所在目录 |
| `EmployeeDocs::fetchTypeName($fkTypeDocument)` | `string` | 旧库文档类型的名称 |
| `EmployeeDocs::storedFileNames($recordId, $basedir)` | `string[]` | 旧库某条记录已存储的文件名 |
| `verifyToken($token)` | `bool` | 写操作必须校验 CSRF 令牌（表单中用 `newToken()` 输出） |

**页面入口的固定写法**

```php
require_once DOL_DOCUMENT_ROOT.'/main.inc.php';
dol_include_once('sghr/lib/sghr.lib.php');

if (!isModEnabled('sghr')) accessforbidden();
if (empty($user->id) || $user->socid > 0) accessforbidden();   // 仅内部用户

// 列表页：先取范围，再让 SQL 永远带范围条件
if (sghr_get_scope($db, $user, 'payroll', 'view') === '') accessforbidden();
$sql .= sghr_payroll_restrict_sql($db, $user, 'view', 'pl.fk_user');
$sql .= sghr_payroll_hide_draft_sql($db, $user, 'pl.fk_user', 'pl.status');

// 单条记录：按记录的归属人判断，越权即 403
if (!sghr_can_view_payroll_line($db, $user, (int) $payLine->fk_user, $payLine->status)) accessforbidden();

// 写操作：CSRF 令牌 + 编辑范围（永远不要只靠按钮隐藏）
if (in_array($action, array('approve', 'delete'), true)) {
	if (!verifyToken(GETPOST('token', 'aZ09'))) accessforbidden();
	if (!sghr_can_edit_user($db, $user, 'payroll', (int) $payLine->fk_user)) accessforbidden();
}
```

**约定**

- `User::hasRight()` 没有管理员旁路，模块未启用时返回 0：判断单项权限时写成
  `$user->admin || $user->hasRight('sghr', 'payroll', 'approve')`。
- `GETPOST()` 的 `mode`、`fk_user` 等参数只能用来**缩小**范围；用它筛选他人记录前必须先
  调用 `sghr_can_view_user()`。
- 权限定义在 `core/modules/modSghr.class.php`（`$this->rights`），新增权限默认值必须是 0，
  说明文字写在 `langs/en_US/sghr.lang` 与 `langs/zh_CN/sghr.lang` 的 `Permission<id>` /
  `Permission<id>b` 键。
- 新增或修改权限后，需要运行一次 `reload_menus.php` 才会写入数据库并授予管理员。
- 菜单和页签上的权限字符串由核心的 `verifCond()` / `dol_eval_standard()` 求值，只能使用它
  白名单里的方法和变量，**不能调用 `sghr_*` 函数**。因此菜单里显示出来的页面，页面入口
  仍然必须自己再校验一次，页签（tab）也一样。
- 写操作一律 `POST` + `verifyToken()`。使用核心 `Form::formconfirm()` 时要传
  `$useajax = 0`，否则确认请求会以带令牌的 GET 发出。
- 旧库工资类记录的三个入口（`employeedocs/card.php`、`z-actions/create.php`、
  `z-actions/edit.php`）都调用 `sghr_can_access_legacy_payroll_document()`；新增页面请沿用，
  不要只判断 `docs→read` / `docs→write`。
