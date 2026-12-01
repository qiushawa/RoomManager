/**
 * 學期相關：學年為民國年，1 = 上學期、2 = 下學期。
 */

/** 學期顯示名稱（例：114 學年上學期） */
export const semesterLabel = (academicYear: number, semester: 1 | 2): string =>
    `${academicYear} 學年${semester === 1 ? '上學期' : '下學期'}`;

/**
 * 學期的預設起訖日：上學期 8/1 – 隔年 1/31，下學期 2/1 – 7/31。
 * 只作為新增學期時的預填值，可自行修改。
 */
export const defaultSemesterRange = (
    academicYear: number,
    semester: 1 | 2,
): { start_date: string; end_date: string } => {
    const year = academicYear + 1911;
    return semester === 1
        ? { start_date: `${year}-08-01`, end_date: `${year + 1}-01-31` }
        : { start_date: `${year + 1}-02-01`, end_date: `${year + 1}-07-31` };
};
