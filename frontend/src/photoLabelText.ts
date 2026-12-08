const replacements: Record<string,string> = {
  FFR:'𝓕𝓕ℜ',
  VVCOM:'𝓥𝓥𝓒𝓞𝓜',
  JURA:'𝓙𝓾𝓻𝓪',
  GIROD:'𝓖𝓲𝓻𝓸𝓭',
  VEDETTE:'Vê Đét',
  ODO:'ÔĐô',
  VERITABLE:'𝓥𝓮𝓻𝓲𝓽𝓪𝓫𝓵𝓮',
  CUCKOO:'Cúc Cu',
  LFS:'𝓛𝓕𝓢',
  SLIGH:'𝓢𝓵𝓲𝓰𝓱',
  KIENZLE:'𝓚𝓲𝓮𝓷𝔃𝓵𝓮',
  JUNGHANS:'𝓙𝓾𝓷𝓰𝓱𝓪𝓷𝓼',
}

export function photoLabelName(name:string):string {
  const caption=name.replace(/(^|[^\p{L}\p{M}\p{N}_])đồng\s+hồ(?=$|[^\p{L}\p{M}\p{N}_])/giu,'$1').replace(/\s+/g,' ').trim()
  return caption.replace(
    /[\p{L}\p{M}\p{N}_]+/gu,
    word=>replacements[word.toLocaleUpperCase('vi-VN')] ?? word.toLocaleUpperCase('vi-VN'),
  )
}
