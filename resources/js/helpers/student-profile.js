const locationPrefixes = {
    en: /^(?:village|phum|commune|khum|sangkat|sk\.?|district|srok|sruk|khan|province|capital)\s+/i,
};

// Only remove a label for this administrative level. Other labels can be
// part of the actual name, such as the village ក្រុងថ្មី.
export function cleanKhmerLocationName(value, type) {
    const prefixes = {
        village: /^(?:ភូមិ)\s*/u,
        commune: /^(?:ឃុំ|សង្កាត់)\s*/u,
        district: /^(?:ស្រុក|ខណ្ឌ|ក្រុង)\s*/u,
        province: /^(?:ខេត្ត|រាជធានី)\s*/u,
    };
    const name = String(value || '').trim();
    return prefixes[type] ? name.replace(prefixes[type], '').trim() : name;
}

export function formatStudentBirthplace(student = {}, language = "kh") {
    const suffix = language === "kh" ? "kh" : "en";
    const province = student.birth_province;
    const phnomPenh = /phnom\s*penh/i.test((province ? province.province_name_en : student.birth_province_en) || "")
        || /ភ្នំពេញ/.test((province ? province.province_name_kh : student.birth_province_kh) || "");
    const labels = language === "kh"
        ? ["ភូមិ", phnomPenh ? "សង្កាត់" : "ឃុំ", phnomPenh ? "ខណ្ឌ" : "ស្រុក", phnomPenh ? "រាជធានី" : "ខេត្ត"]
        : ["Phum", phnomPenh ? "Sangkat" : "Khum", phnomPenh ? "Khan" : "Sruk", ""];
    return ["village", "commune", "district", "province"].map((type, index) => {
        const location = student[`birth_${type}`];
        let name = String((location ? location[`${type}_name_${suffix}`] : student[`birth_${type}_${suffix}`]) || "").trim();
        if (!name) return "";
        if (type === "province" && phnomPenh) name = suffix === "kh" ? "ភ្នំពេញ" : "Phnom Penh";
        // Imported location names may already include their administrative label.
        if (suffix === 'kh') name = cleanKhmerLocationName(name, type);
        else while (locationPrefixes.en.test(name)) name = name.replace(locationPrefixes.en, "").trim();
        if (suffix === "en" && type === "province") name = name.replace(/\s+(?:province|capital)$/i, "").trim();
        return name ? `${labels[index]}${suffix === "en" && labels[index] ? " " : ""}${name}` : "";
    }).filter(Boolean).join(language === "kh" ? " " : ", ") || "-";
}
